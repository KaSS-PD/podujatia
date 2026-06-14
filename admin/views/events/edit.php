<?php defined( 'ABSPATH' ) || exit;
$is_new = ! $event;
$halls_for_venue    = $event ? KSS_DB::get_halls( (int)$event->venue_id ) : [];
$blockings_for_hall = $event ? KSS_DB::get_blockings( (int)$event->hall_id ) : [];
$post_id            = $event ? KSS_CPT::get_post_id( (int)$event->id ) : 0;
$selected_slugs     = $post_id ? wp_get_post_terms( $post_id, 'kss_event_cat', [ 'fields' => 'slugs' ] ) : [];
$sekcia_slugs       = [ 'galeria', 'filmovy-klub', 'kniznica' ];
$current_sekcia     = '';
foreach ( $sekcia_slugs as $_s ) { if ( in_array( $_s, $selected_slugs ) ) { $current_sekcia = $_s; break; } }
$current_top        = in_array( 'top-podujatia', $selected_slugs );
$photo_gallery      = $post_id ? get_post_meta( $post_id, '_kss_photo_gallery', true ) : '';
$current_parent_id  = (int) ( $event->parent_event_id ?? 0 );
$current_event_id   = $event ? (int) $event->id : 0;
$current_parent_label = '';
if ( $current_parent_id ) {
    $pe = KSS_DB::get_event( $current_parent_id );
    if ( $pe ) $current_parent_label = $pe->title . ' (' . date_i18n( 'd.m.Y', strtotime( $pe->date_start ) ) . ')';
}
?>
<div class="wrap kss-wrap">
    <h1><?php echo $is_new ? esc_html__( 'Nové podujatie', KSS_TEXT_DOMAIN ) : esc_html__( 'Upraviť podujatie', KSS_TEXT_DOMAIN ); ?></h1>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="kss-event-form">
        <?php wp_nonce_field( 'kss_save_event' ); ?>
        <input type="hidden" name="action"   value="kss_save_event">
        <input type="hidden" name="event_id" value="<?php echo $is_new ? 0 : (int)$event->id; ?>">

        <div class="kss-form-grid">

            <!-- Left column -->
            <div class="kss-form-col kss-form-col--wide">

                <div class="kss-card">
                    <h2><?php esc_html_e( 'Základné údaje', KSS_TEXT_DOMAIN ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th><label for="title"><?php esc_html_e( 'Titul', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td><input type="text" name="title" id="title" class="regular-text" value="<?php echo esc_attr( $event->title ?? '' ); ?>" required></td>
                        </tr>
                        <tr>
                            <th><label for="event_type"><?php esc_html_e( 'Typ', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td>
                                <select name="event_type" id="event_type">
                                    <option value="predstavenie" <?php selected( $event->event_type ?? 'predstavenie', 'predstavenie' ); ?>><?php esc_html_e( 'Predstavenie', KSS_TEXT_DOMAIN ); ?></option>
                                    <option value="vystava"      <?php selected( $event->event_type ?? '', 'vystava' ); ?>><?php esc_html_e( 'Výstava', KSS_TEXT_DOMAIN ); ?></option>
                                    <option value="ine"          <?php selected( $event->event_type ?? '', 'ine' ); ?>><?php esc_html_e( 'Iné', KSS_TEXT_DOMAIN ); ?></option>
                                </select>
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Začiatok', KSS_TEXT_DOMAIN ); ?></th>
                            <td>
                                <input type="date" name="date_start" id="date_start" value="<?php echo esc_attr( $event->date_start ?? '' ); ?>" required>
                                <input type="time" name="time_start" id="time_start" value="<?php echo esc_attr( $event->time_start ?? '' ); ?>" required>
                                <span style="margin-left:12px;white-space:nowrap">
                                    <?php esc_html_e( 'Trvanie:', KSS_TEXT_DOMAIN ); ?>
                                    <input type="number" id="kss-duration" value="2" min="0" step="0.5" style="width:60px;margin:0 4px">
                                    <?php esc_html_e( 'hod.', KSS_TEXT_DOMAIN ); ?>
                                </span>
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Koniec', KSS_TEXT_DOMAIN ); ?></th>
                            <td>
                                <input type="date" name="date_end" id="date_end" value="<?php echo esc_attr( $event->date_end ?? '' ); ?>">
                                <input type="time" name="time_end" id="time_end" value="<?php echo esc_attr( $event->time_end ?? '' ); ?>">
                                <p class="description" style="margin-top:4px"><?php esc_html_e( 'Pre viacdenné podujatia (výstavy) sem zadaj posledný deň.', KSS_TEXT_DOMAIN ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label><?php esc_html_e( 'Popis', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td>
                                <?php wp_editor( $event->description ?? '', 'description', [ 'textarea_name' => 'description', 'media_buttons' => false, 'teeny' => true, 'textarea_rows' => 6 ] ); ?>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="kss-venue-select"><?php esc_html_e( 'Priestor', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td>
                                <select name="venue_id" id="kss-venue-select" class="regular-text" required>
                                    <option value=""><?php esc_html_e( '– Vybrať priestor –', KSS_TEXT_DOMAIN ); ?></option>
                                    <?php foreach ( $venues as $v ) : ?>
                                        <option value="<?php echo (int)$v->id; ?>" <?php selected( $event->venue_id ?? '', $v->id ); ?>><?php echo esc_html( $v->name ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr id="kss-row-hall" <?php echo empty( $event->venue_id ) ? 'style="display:none"' : ''; ?>>
                            <th><label for="kss-hall-select"><?php esc_html_e( 'Sála', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td>
                                <select name="hall_id" id="kss-hall-select" class="regular-text" required>
                                    <option value=""><?php esc_html_e( '– Vybrať sálu –', KSS_TEXT_DOMAIN ); ?></option>
                                    <?php foreach ( $halls_for_venue as $h ) : ?>
                                        <option value="<?php echo (int)$h->id; ?>" <?php selected( $event->hall_id ?? '', $h->id ); ?>><?php echo esc_html( $h->name ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <tr id="kss-row-blocking" <?php echo empty( $event->hall_id ) ? 'style="display:none"' : ''; ?>>
                            <th><label for="blocking_id"><?php esc_html_e( 'Blokovanie', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td>
                                <select name="blocking_id" id="blocking_id" class="regular-text">
                                    <option value=""><?php esc_html_e( '– Bez blokovania –', KSS_TEXT_DOMAIN ); ?></option>
                                    <?php foreach ( $blockings_for_hall as $bl ) : ?>
                                        <option value="<?php echo (int)$bl->id; ?>" <?php selected( $event->blocking_id ?? '', $bl->id ); ?>><?php echo esc_html( $bl->name ); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                        </tr>
                        <!-- Price rows inserted here dynamically by JS (.kss-price-row) -->
                        <tr id="kss-row-discounts" <?php echo empty( $event->hall_id ) ? 'style="display:none"' : ''; ?>>
                            <th><?php esc_html_e( 'Zľavy', KSS_TEXT_DOMAIN ); ?></th>
                            <td>
                                <div id="kss-discounts-container">
                                <?php foreach ( $discounts as $d ) : ?>
                                    <div class="kss-discount-row" style="display:flex;gap:6px;align-items:center;margin-bottom:4px">
                                        <input type="text" name="disc_name[]" value="<?php echo esc_attr( $d->name ); ?>" placeholder="<?php esc_attr_e( 'Názov', KSS_TEXT_DOMAIN ); ?>" style="width:160px" required>
                                        <input type="number" name="disc_value[]" value="<?php echo esc_attr( $d->value ); ?>" step="0.01" min="0" placeholder="0" style="width:80px">
                                        <select name="disc_type[]">
                                            <option value="percent" <?php selected( $d->type, 'percent' ); ?>><?php esc_html_e( '% zľava', KSS_TEXT_DOMAIN ); ?></option>
                                            <option value="fixed"   <?php selected( $d->type, 'fixed' );   ?>><?php esc_html_e( '€ zľava', KSS_TEXT_DOMAIN ); ?></option>
                                            <option value="zero"    <?php selected( $d->type, 'zero' );    ?>><?php esc_html_e( 'Zadarmo', KSS_TEXT_DOMAIN ); ?></option>
                                        </select>
                                        <button type="button" class="button kss-remove-discount">&times;</button>
                                    </div>
                                <?php endforeach; ?>
                                </div>
                                <button type="button" class="button" id="kss-add-discount" style="margin-top:4px"><?php esc_html_e( '+ Pridať ďalšiu zľavu', KSS_TEXT_DOMAIN ); ?></button>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="event_slug"><?php esc_html_e( 'Slug (URL)', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td>
                                <?php
                                $current_slug = '';
                                if ( $post_id ) {
                                    $p = get_post( $post_id );
                                    $current_slug = $p ? $p->post_name : '';
                                }
                                ?>
                                <code style="margin-right:6px"><?php echo esc_html( home_url( '/podujatia/' ) ); ?></code>
                                <input type="text" name="event_slug" id="event_slug" value="<?php echo esc_attr( $current_slug ); ?>"
                                       style="width:220px" placeholder="<?php esc_attr_e( 'generuje sa automaticky', KSS_TEXT_DOMAIN ); ?>">
                                <p class="description"><?php esc_html_e( 'Iba malé písmená, číslice a pomlčky. Prázdne = vygeneruje sa z titulu.', KSS_TEXT_DOMAIN ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="kss-parent-search"><?php esc_html_e( 'Nadriadené podujatie', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td>
                                <input type="hidden" name="parent_event_id" id="kss-parent-id" value="<?php echo $current_parent_id; ?>">
                                <input type="text" id="kss-parent-search" class="regular-text"
                                       value="<?php echo esc_attr( $current_parent_label ); ?>"
                                       placeholder="<?php esc_attr_e( 'Hľadať podujatie...', KSS_TEXT_DOMAIN ); ?>"
                                       autocomplete="off" style="width:360px">
                                <button type="button" id="kss-parent-clear" style="margin-left:6px;<?php echo $current_parent_id ? '' : 'display:none'; ?>"
                                        class="button">&times; <?php esc_html_e( 'Zrušiť', KSS_TEXT_DOMAIN ); ?></button>
                                <p class="description" style="margin-top:4px"><?php esc_html_e( 'Nechajte prázdne pre samostatné podujatie.', KSS_TEXT_DOMAIN ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="cover_image_id"><?php esc_html_e( 'Náhľad', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td>
                                <input type="hidden" name="cover_image_id" id="cover_image_id" value="<?php echo (int)( $event->cover_image_id ?? 0 ); ?>">
                                <button type="button" class="button" id="kss-pick-image"><?php esc_html_e( 'Vybrať obrázok', KSS_TEXT_DOMAIN ); ?></button>
                                <button type="button" class="button" id="kss-remove-image" <?php echo empty( $event->cover_image_id ) ? 'style="display:none"' : ''; ?>>&times; <?php esc_html_e( 'Odstrániť', KSS_TEXT_DOMAIN ); ?></button>
                                <span id="kss-image-preview">
                                    <?php if ( ! empty( $event->cover_image_id ) ) : ?>
                                        <?php echo wp_get_attachment_image( $event->cover_image_id, [ 120, 80 ] ); ?>
                                    <?php endif; ?>
                                </span>
                                <p class="description"><?php esc_html_e( 'Zobrazuje sa v zozname podujatí.', KSS_TEXT_DOMAIN ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><label for="poster_image_id"><?php esc_html_e( 'Plagát', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td>
                                <input type="hidden" name="poster_image_id" id="poster_image_id" value="<?php echo (int)( $event->poster_image_id ?? 0 ); ?>">
                                <button type="button" class="button" id="kss-pick-poster"><?php esc_html_e( 'Vybrať plagát', KSS_TEXT_DOMAIN ); ?></button>
                                <button type="button" class="button" id="kss-remove-poster" <?php echo empty( $event->poster_image_id ) ? 'style="display:none"' : ''; ?>>&times; <?php esc_html_e( 'Odstrániť', KSS_TEXT_DOMAIN ); ?></button>
                                <span id="kss-poster-preview">
                                    <?php if ( ! empty( $event->poster_image_id ) ) : ?>
                                        <?php echo wp_get_attachment_image( $event->poster_image_id, [ 120, 80 ] ); ?>
                                    <?php endif; ?>
                                </span>
                                <p class="description"><?php esc_html_e( 'Zobrazuje sa na stránke podujatia.', KSS_TEXT_DOMAIN ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Zrušené', KSS_TEXT_DOMAIN ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="kss_cancelled" id="kss-cancelled" value="1"
                                           <?php checked( ( $event->status ?? '' ) === 'cancelled' ); ?>>
                                    <?php esc_html_e( 'Označiť ako zrušené', KSS_TEXT_DOMAIN ); ?>
                                </label>
                            </td>
                        </tr>
                    </table>
                    <!-- Hidden status field — driven by JS from the checkboxes above -->
                    <input type="hidden" name="status" id="kss-status-hidden" value="<?php echo esc_attr( $event->status ?? 'draft' ); ?>">
                </div>

                <div class="kss-card">
                    <h2><?php esc_html_e( 'Zaradenie', KSS_TEXT_DOMAIN ); ?></h2>

                    <p style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.05em;color:#555;margin:0 0 6px"><?php esc_html_e( 'Sekcia', KSS_TEXT_DOMAIN ); ?></p>
                    <?php
                    $sekcia_options = [
                        ''             => __( 'Žiadna sekcia', KSS_TEXT_DOMAIN ),
                        'galeria'      => __( 'Galéria', KSS_TEXT_DOMAIN ),
                        'filmovy-klub' => __( 'Filmový klub FK\'93', KSS_TEXT_DOMAIN ),
                        'kniznica'     => __( 'Knižnica', KSS_TEXT_DOMAIN ),
                    ];
                    foreach ( $sekcia_options as $val => $label ) : ?>
                    <label style="display:block;margin-bottom:5px">
                        <input type="radio" name="kss_sekcia" value="<?php echo esc_attr( $val ); ?>"
                               <?php checked( $current_sekcia, $val ); ?>>
                        <?php echo esc_html( $label ); ?>
                    </label>
                    <?php endforeach; ?>

                    <hr style="margin:10px 0;border:none;border-top:1px solid #eee">

                    <p style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.05em;color:#555;margin:0 0 6px"><?php esc_html_e( 'Príznak', KSS_TEXT_DOMAIN ); ?></p>
                    <label style="display:block">
                        <input type="checkbox" name="kss_top" value="1" <?php checked( $current_top ); ?>>
                        <?php esc_html_e( 'Top podujatia', KSS_TEXT_DOMAIN ); ?>
                    </label>
                </div>

                <div class="kss-card">
                    <h2><?php esc_html_e( 'Fotogaléria', KSS_TEXT_DOMAIN ); ?></h2>
                    <p class="description" style="margin-bottom:8px"><?php esc_html_e( 'Pridajte fotky po podujatí (fotoreport).', KSS_TEXT_DOMAIN ); ?></p>
                    <input type="hidden" name="photo_gallery" id="kss-photo-gallery" value="<?php echo esc_attr( $photo_gallery ); ?>">
                    <div id="kss-gallery-preview" style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:8px">
                        <?php
                        if ( $photo_gallery ) {
                            foreach ( array_filter( array_map( 'intval', explode( ',', $photo_gallery ) ) ) as $att_id ) {
                                $img = wp_get_attachment_image_url( $att_id, 'thumbnail' );
                                if ( $img ) {
                                    echo '<img src="' . esc_url( $img ) . '" data-id="' . (int)$att_id . '"'
                                        . ' style="width:60px;height:60px;object-fit:cover;border-radius:4px;cursor:pointer"'
                                        . ' title="Kliknúť na odstránenie" class="kss-gallery-thumb">';
                                }
                            }
                        }
                        ?>
                    </div>
                    <button type="button" class="button" id="kss-add-gallery"><?php esc_html_e( '+ Pridať fotky', KSS_TEXT_DOMAIN ); ?></button>
                </div>

            </div>

            <!-- Right column / sidebar -->
            <div class="kss-form-col kss-form-col--narrow">

                <div class="kss-card">
                    <h2><?php esc_html_e( 'Viditeľnosť', KSS_TEXT_DOMAIN ); ?></h2>
                    <table class="form-table">
                        <tr>
                            <th><?php esc_html_e( 'Publikované', KSS_TEXT_DOMAIN ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="kss_published" id="kss-published" value="1"
                                           <?php checked( ( $event->status ?? 'draft' ) === 'active' ); ?>>
                                    <?php esc_html_e( 'Zobraziť na webe', KSS_TEXT_DOMAIN ); ?>
                                </label>
                            </td>
                        </tr>

                        <!-- Pokladňa -->
                        <tr>
                            <th><?php esc_html_e( 'Pokladňa', KSS_TEXT_DOMAIN ); ?></th>
                            <td><label><input type="checkbox" name="show_on_pos" id="kss-show-pos" value="1" <?php checked( $event->show_on_pos ?? 0 ); ?>> <?php esc_html_e( 'Zobraziť na pokladni', KSS_TEXT_DOMAIN ); ?></label></td>
                        </tr>
                        <tr class="kss-pos-sub" <?php echo empty( $event->show_on_pos ) ? 'style="display:none"' : ''; ?>>
                            <th><label for="block_from_hours"><?php esc_html_e( 'Blokovať pred (hod.)', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td><input type="number" name="block_from_hours" id="block_from_hours" value="<?php echo (int)( $event->block_from_hours ?? 0 ); ?>" min="0" class="small-text"></td>
                        </tr>
                        <tr class="kss-pos-sub" <?php echo empty( $event->show_on_pos ) ? 'style="display:none"' : ''; ?>>
                            <th><label for="reservation_validity_days"><?php esc_html_e( 'Platnosť rezervácie (dni)', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td><input type="number" name="reservation_validity_days" id="reservation_validity_days" value="<?php echo (int)( $event->reservation_validity_days ?? 3 ); ?>" min="1" class="small-text"></td>
                        </tr>

                        <!-- Online predaj -->
                        <?php $online_disabled = empty( $event->show_on_pos ); ?>
                        <tr>
                            <th><?php esc_html_e( 'Online predaj', KSS_TEXT_DOMAIN ); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="is_online" id="kss-is-online" value="1"
                                           <?php checked( $event->is_online ?? 0 ); ?>
                                           <?php echo $online_disabled ? 'disabled' : ''; ?>>
                                    <?php esc_html_e( 'Aktivovať online predaj', KSS_TEXT_DOMAIN ); ?>
                                </label>
                            </td>
                        </tr>
                        <tr class="kss-online-sub" <?php echo empty( $event->is_online ) ? 'style="display:none"' : ''; ?>>
                            <th><label for="max_online"><?php esc_html_e( 'Max. online', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td>
                                <input type="number" name="max_online" id="max_online" value="<?php echo ( (int)( $event->max_online ?? 0 ) ) ?: ''; ?>" min="0" class="small-text" placeholder="<?php esc_attr_e( 'bez limitu', KSS_TEXT_DOMAIN ); ?>">
                            </td>
                        </tr>
                        <tr class="kss-online-sub" <?php echo empty( $event->is_online ) ? 'style="display:none"' : ''; ?>>
                            <th><label for="reserve_from"><?php esc_html_e( 'Online od', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td><input type="datetime-local" name="reserve_from" id="reserve_from" value="<?php echo esc_attr( $event->reserve_from ? str_replace( ' ', 'T', $event->reserve_from ) : '' ); ?>"></td>
                        </tr>
                        <tr class="kss-online-sub" <?php echo empty( $event->is_online ) ? 'style="display:none"' : ''; ?>>
                            <th><label for="max_pos"><?php esc_html_e( 'Max. pokladňa', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td>
                                <input type="number" name="max_pos" id="max_pos" value="<?php echo ( (int)( $event->max_pos ?? 0 ) ) ?: ''; ?>" min="0" class="small-text" placeholder="<?php esc_attr_e( 'bez limitu', KSS_TEXT_DOMAIN ); ?>">
                            </td>
                        </tr>

                        <!-- Nečíslovaný predaj -->
                        <tr>
                            <th><?php esc_html_e( 'Nečíslovaný predaj', KSS_TEXT_DOMAIN ); ?></th>
                            <td><label><input type="checkbox" name="is_unnumbered" id="kss-is-unnumbered" value="1" <?php checked( $event->is_unnumbered ?? 0 ); ?>></label></td>
                        </tr>
                        <tr class="kss-unnumbered-sub" <?php echo empty( $event->is_unnumbered ) ? 'style="display:none"' : ''; ?>>
                            <th><label for="total_capacity"><?php esc_html_e( 'Kapacita', KSS_TEXT_DOMAIN ); ?></label></th>
                            <td><input type="number" name="total_capacity" id="total_capacity" value="<?php echo (int)( $event->total_capacity ?? 0 ) ?: ''; ?>" min="1" class="small-text" <?php echo ! empty( $event->is_unnumbered ) ? 'required' : ''; ?>></td>
                        </tr>
                    </table>
                </div>

            </div>
        </div><!-- .kss-form-grid -->

        <p class="submit">
            <button type="submit" class="button button-primary"><?php esc_html_e( 'Uložiť podujatie', KSS_TEXT_DOMAIN ); ?></button>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-ticketing' ) ); ?>" class="button"><?php esc_html_e( 'Zrušiť', KSS_TEXT_DOMAIN ); ?></a>
        </p>
    </form>
</div>

<script>
(function($){
    // Duration ↔ end datetime logic.
    function applyDuration() {
        var dateVal = $('#date_start').val();
        var timeVal = $('#time_start').val();
        var dur     = parseFloat($('#kss-duration').val());
        if (!dateVal || !timeVal || isNaN(dur) || dur <= 0) return;
        var start = new Date(dateVal + 'T' + timeVal);
        var end   = new Date(start.getTime() + dur * 3600000);
        var pad   = function(n){ return String(n).padStart(2,'0'); };
        $('#date_end').val(end.getFullYear() + '-' + pad(end.getMonth()+1) + '-' + pad(end.getDate()));
        $('#time_end').val(pad(end.getHours()) + ':' + pad(end.getMinutes()));
    }
    $('#date_start, #time_start, #kss-duration').on('change', applyDuration);
    // Manual edit of end → clear duration.
    $('#date_end, #time_end').on('change', function(){
        $('#kss-duration').val('');
    });
    // On load: if no end set yet, compute from duration.
    if (!$('#date_end').val() && !$('#time_end').val()) {
        applyDuration();
    }

    // Media picker for cover image (náhľad).
    var frame;
    $('#kss-pick-image').on('click', function(){
        if ( frame ) { frame.open(); return; }
        frame = wp.media({ title: '<?php echo esc_js( __( 'Vybrať náhľad', KSS_TEXT_DOMAIN ) ); ?>', multiple: false });
        frame.on('select', function(){
            var att = frame.state().get('selection').first().toJSON();
            $('#cover_image_id').val( att.id );
            var url = att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url;
            $('#kss-image-preview').html('<img src="'+ url +'" style="max-height:60px;margin-left:8px">');
            $('#kss-remove-image').show();
        });
        frame.open();
    });
    $('#kss-remove-image').on('click', function(){
        $('#cover_image_id').val('0');
        $('#kss-image-preview').empty();
        $(this).hide();
    });

    // Media picker for poster (plagát).
    var posterFrame;
    $('#kss-pick-poster').on('click', function(){
        if ( posterFrame ) { posterFrame.open(); return; }
        posterFrame = wp.media({ title: '<?php echo esc_js( __( 'Vybrať plagát', KSS_TEXT_DOMAIN ) ); ?>', multiple: false });
        posterFrame.on('select', function(){
            var att = posterFrame.state().get('selection').first().toJSON();
            $('#poster_image_id').val( att.id );
            var url = att.sizes && att.sizes.thumbnail ? att.sizes.thumbnail.url : att.url;
            $('#kss-poster-preview').html('<img src="'+ url +'" style="max-height:60px;margin-left:8px">');
            $('#kss-remove-poster').show();
        });
        posterFrame.open();
    });
    $('#kss-remove-poster').on('click', function(){
        $('#poster_image_id').val('0');
        $('#kss-poster-preview').empty();
        $(this).hide();
    });

    // Venue → halls cascade.
    $('#kss-venue-select').on('change', function(){
        var vid = $(this).val();
        $('#kss-row-hall').toggle(!!vid);
        $('#kss-row-blocking').hide();
        $('#kss-row-discounts').hide();
        $('.kss-price-row').remove();
        $('#kss-hall-select').empty().append('<option value=""><?php echo esc_js( __( '– Vybrať sálu –', KSS_TEXT_DOMAIN ) ); ?></option>');
        $('#blocking_id').empty().append('<option value=""><?php echo esc_js( __( '– Bez blokovania –', KSS_TEXT_DOMAIN ) ); ?></option>');
        if (!vid) return;
        $.get( KSS_Admin.ajax_url, { action:'kss_get_halls', venue_id: vid, nonce: KSS_Admin.nonce }, function(r){
            if (!r.success) return;
            $.each( r.data, function(_,h){
                $('#kss-hall-select').append('<option value="'+h.id+'">'+h.name+'</option>');
            });
        });
    });

    // Hall → blockings cascade.
    $('#kss-hall-select').on('change', function(){
        var hid = $(this).val();
        $('#kss-row-blocking').toggle(!!hid);
        $('.kss-price-row').remove();
        $('#blocking_id').empty().append('<option value=""><?php echo esc_js( __( '– Bez blokovania –', KSS_TEXT_DOMAIN ) ); ?></option>');
        if (!hid) { $('#kss-row-discounts').hide(); return; }
        $.get( KSS_Admin.ajax_url, { action:'kss_get_blockings', hall_id: hid, nonce: KSS_Admin.nonce }, function(r){
            if (!r.success) return;
            $.each( r.data, function(_,b){
                $('#blocking_id').append('<option value="'+b.id+'">'+b.name+'</option>');
            });
            renderPriceRows([1]);
            $('#kss-row-discounts').show();
        });
    });

    // Existing prices indexed by tier for pre-fill.
    var KSS_SavedPrices = <?php
        $pm = [];
        foreach ( $prices as $p ) { $pm[ (int)$p->tier ] = [ 'name' => $p->name, 'price' => (float)$p->price ]; }
        echo wp_json_encode( $pm );
    ?>;

    var VARIANT_LABELS = ['', 'Cena 1', 'Cena 2', 'Cena 3', 'Cena 4'];

    function renderPriceRows(tiers) {
        $('.kss-price-row').remove();
        // Cena 1 is always first
        if (tiers.indexOf(1) === -1) tiers.unshift(1);
        var anchor = $('#kss-row-blocking');
        $.each(tiers, function(_, tier){
            var saved  = KSS_SavedPrices[tier] || {};
            var label  = VARIANT_LABELS[tier] || ('Cena ' + tier);
            var price  = saved.price !== undefined ? saved.price : '';
            var $row   = $(
                '<tr class="kss-price-row">' +
                '<th>' + label + '</th>' +
                '<td>' +
                    '<input type="hidden" name="price_tier[]" value="' + tier + '">' +
                    '<input type="number" name="price_value[]" value="' + price + '" placeholder="0.00" step="0.01" min="0" style="width:120px"> €' +
                '</td>' +
                '</tr>'
            );
            $row.insertAfter(anchor);
            anchor = $row;
        });
    }

    function loadVariantPrices(blockingId) {
        if (!blockingId) {
            renderPriceRows([1]);
            return;
        }
        $.get( KSS_Admin.ajax_url, { action:'kss_get_blocking_variants', blocking_id: blockingId, nonce: KSS_Admin.nonce }, function(r){
            if (!r.success) return;
            renderPriceRows(r.data);
        });
    }

    // Blocking → variant prices cascade.
    $('#blocking_id').on('change', function(){
        loadVariantPrices($(this).val());
    });

    // On page load: if hall already selected, load prices and show discounts.
    var initHallId = '<?php echo (int)( $event->hall_id ?? 0 ); ?>';
    var initBlockingId = '<?php echo (int)( $event->blocking_id ?? 0 ); ?>';
    if (initHallId) {
        loadVariantPrices(initBlockingId !== '0' ? initBlockingId : null);
        $('#kss-row-discounts').show();
    }

    // Visibility logic: published + cancelled → derive hidden status field.
    function updateStatus() {
        var cancelled = $('#kss-cancelled').is(':checked');
        var published = $('#kss-published').is(':checked');
        $('#kss-status-hidden').val( cancelled ? 'cancelled' : (published ? 'active' : 'draft') );
    }
    $('#kss-published, #kss-cancelled').on('change', updateStatus);
    updateStatus();

    // Pokladňa → show/hide sub-rows + enable/disable Online predaj.
    $('#kss-show-pos').on('change', function(){
        var on = $(this).is(':checked');
        $('.kss-pos-sub').toggle(on);
        $('#kss-is-online').prop('disabled', !on);
        if (!on) {
            $('#kss-is-online').prop('checked', false);
            $('.kss-online-sub').hide();
        }
    });

    // Online predaj → show/hide sub-rows.
    $('#kss-is-online').on('change', function(){
        $('.kss-online-sub').toggle($(this).is(':checked'));
    });

    // Nečíslovaný predaj → show/hide kapacita, toggle required.
    $('#kss-is-unnumbered').on('change', function(){
        var on = $(this).is(':checked');
        $('.kss-unnumbered-sub').toggle(on);
        $('#total_capacity').prop('required', on);
    });

    // Photo gallery — WP media picker.
    var galleryFrame;
    var galleryIds = ($('#kss-photo-gallery').val() || '').split(',').filter(Boolean).map(Number);

    function syncGalleryField() {
        $('#kss-photo-gallery').val(galleryIds.join(','));
    }
    function refreshGalleryThumbs() {
        var container = $('#kss-gallery-preview').empty();
        galleryIds.forEach(function(id){
            if (!id) return;
            var att = wp.media.attachment(id);
            att.fetch().then(function(){
                var sizes = att.get('sizes');
                var url   = sizes && sizes.thumbnail ? sizes.thumbnail.url : att.get('url');
                container.append(
                    '<img src="'+url+'" data-id="'+id+'" title="Kliknúť na odstránenie"'+
                    ' style="width:60px;height:60px;object-fit:cover;border-radius:4px;cursor:pointer;border:2px solid #ccc"'+
                    ' class="kss-gallery-thumb">'
                );
            });
        });
        syncGalleryField();
    }

    $(document).on('click', '.kss-gallery-thumb', function(){
        var id = parseInt($(this).data('id'), 10);
        galleryIds = galleryIds.filter(function(i){ return i !== id; });
        $(this).remove();
        syncGalleryField();
    });

    $('#kss-add-gallery').on('click', function(){
        if (galleryFrame) { galleryFrame.open(); return; }
        galleryFrame = wp.media({ title: 'Vybrať fotky', multiple: true, library: { type: 'image' } });
        galleryFrame.on('select', function(){
            galleryFrame.state().get('selection').each(function(att){
                if (galleryIds.indexOf(att.id) === -1) galleryIds.push(att.id);
            });
            refreshGalleryThumbs();
        });
        galleryFrame.open();
    });

    // Discount row template.
    var discRowTpl =
        '<div class="kss-discount-row" style="display:flex;gap:6px;align-items:center;margin-bottom:4px">' +
            '<input type="text" name="disc_name[]" placeholder="<?php esc_attr_e( 'Názov', KSS_TEXT_DOMAIN ); ?>" style="width:160px" required>' +
            '<input type="number" name="disc_value[]" step="0.01" min="0" placeholder="0" style="width:80px">' +
            '<select name="disc_type[]">' +
                '<option value="percent"><?php esc_html_e( "% zľava", KSS_TEXT_DOMAIN ); ?></option>' +
                '<option value="fixed"><?php esc_html_e( "€ zľava", KSS_TEXT_DOMAIN ); ?></option>' +
                '<option value="zero"><?php esc_html_e( "Zadarmo", KSS_TEXT_DOMAIN ); ?></option>' +
            '</select>' +
            '<button type="button" class="button kss-remove-discount">&times;</button>' +
        '</div>';

    $('#kss-add-discount').on('click', function(){
        $('#kss-discounts-container').append(discRowTpl);
    });
    $(document).on('click', '.kss-remove-discount', function(){
        $(this).closest('.kss-discount-row').remove();
    });

    // ── Parent event autocomplete ─────────────────────────────────────────────
    var $parentSearch = $('#kss-parent-search');
    var $parentId     = $('#kss-parent-id');
    var $parentClear  = $('#kss-parent-clear');
    var parentTimer   = null;

    $parentSearch.on('input', function() {
        clearTimeout(parentTimer);
        var q = $(this).val().trim();
        $('#kss-parent-results').remove();
        if ( q.length < 2 ) return;
        parentTimer = setTimeout(function() {
            $.get(ajaxurl, {
                action:   'kss_search_events',
                q:        q,
                exclude:  <?php echo $current_event_id; ?>,
                _wpnonce: '<?php echo wp_create_nonce( 'kss_search_events' ); ?>'
            }, function(data) {
                $('#kss-parent-results').remove();
                if ( ! data.success || ! data.data.length ) return;
                var $ul = $('<ul id="kss-parent-results"></ul>').css({
                    position:'absolute', background:'#fff', border:'1px solid #ccd0d4',
                    borderRadius:'3px', boxShadow:'0 2px 6px rgba(0,0,0,.15)',
                    listStyle:'none', margin:0, padding:0, zIndex:9999,
                    maxHeight:'260px', overflowY:'auto',
                    width: $parentSearch.outerWidth() + 'px'
                });
                $.each(data.data, function(i, item) {
                    $('<li></li>').text(item.label).css({
                        padding:'7px 12px', cursor:'pointer', borderBottom:'1px solid #f0f0f0', fontSize:'13px'
                    }).on('mousedown', function(e) {
                        e.preventDefault();
                        $parentId.val(item.id);
                        $parentSearch.val(item.label);
                        $parentClear.show();
                        $ul.remove();
                    }).hover(function() {
                        $(this).css('background','#f0f6fc');
                    }, function() {
                        $(this).css('background','#fff');
                    }).appendTo($ul);
                });
                $parentSearch.after($ul);
            });
        }, 300);
    });

    $parentSearch.on('blur', function() {
        setTimeout(function() { $('#kss-parent-results').remove(); }, 200);
    });

    $parentClear.on('click', function() {
        $parentId.val(0);
        $parentSearch.val('');
        $(this).hide();
        $('#kss-parent-results').remove();
    });

    // Wrap the search input in a position:relative container
    $parentSearch.wrap('<span style="position:relative;display:inline-block"></span>');

})(jQuery);
</script>
