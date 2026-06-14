<?php defined( 'ABSPATH' ) || exit;

function kss_render_event_rows( array $events, array $master_ids = [], array $event_titles = [] ): void {
    if ( empty( $events ) ) {
        echo '<tr><td colspan="8"><em>' . esc_html__( 'Žiadne podujatia.', KSS_TEXT_DOMAIN ) . '</em></td></tr>';
        return;
    }
    foreach ( $events as $event ) :
        $is_master = isset( $master_ids[ (int) $event->id ] );
        $is_child  = ! empty( $event->parent_event_id );
    ?>
        <tr>
            <td>
                <?php if ( $is_child ) : ?>
                    <span style="color:#aaa;margin-right:4px">↳</span>
                <?php endif; ?>
                <strong>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-ticketing&kss_action=edit&event_id=' . $event->id ) ); ?>" style="text-decoration:none;color:inherit">
                        <?php echo esc_html( $event->title ); ?>
                    </a>
                </strong>
                <?php if ( $is_master ) : ?>
                    <span style="display:inline-block;margin-left:6px;padding:1px 7px;background:#2271b1;color:#fff;border-radius:3px;font-size:11px;font-weight:600;vertical-align:middle">Master</span>
                <?php endif; ?>
            </td>
            <td>
                <?php if ( $is_child && ! empty( $event->parent_event_id ) ) :
                    echo esc_html( $event_titles[ $event->parent_event_id ] ?? '–' );
                else : ?>–<?php endif; ?>
            </td>
            <td><?php echo esc_html( date_i18n( 'd.m.Y H:i', strtotime( $event->date_start . ' ' . $event->time_start ) ) ); ?></td>
            <td><?php echo esc_html( $event->venue_name . ' / ' . $event->hall_name ); ?></td>
            <td><span class="kss-badge kss-badge--<?php echo esc_attr( $event->status ); ?>"><?php echo esc_html( $event->status ); ?></span></td>
            <td><?php echo $event->show_on_pos ? '✔' : '–'; ?></td>
            <td><?php echo $event->is_online ? '✔' : '–'; ?></td>
            <td>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-ticketing&kss_action=edit&event_id=' . $event->id ) ); ?>"><?php esc_html_e( 'Upraviť', KSS_TEXT_DOMAIN ); ?></a>
                &nbsp;|&nbsp;
                <?php if ( ! empty( $event->post_id ) ) : ?>
                    <a href="<?php echo esc_url( get_permalink( (int) $event->post_id ) ); ?>" target="_blank"><?php esc_html_e( 'Zobraziť', KSS_TEXT_DOMAIN ); ?></a>
                    &nbsp;|&nbsp;
                <?php endif; ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
                    <?php wp_nonce_field( 'kss_duplicate_event' ); ?>
                    <input type="hidden" name="action"   value="kss_duplicate_event">
                    <input type="hidden" name="event_id" value="<?php echo (int)$event->id; ?>">
                    <button type="submit" class="button-link"><?php esc_html_e( 'Duplikovať', KSS_TEXT_DOMAIN ); ?></button>
                </form>
                &nbsp;|&nbsp;
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php esc_attr_e( 'Vymazať podujatie?', KSS_TEXT_DOMAIN ); ?>')">
                    <?php wp_nonce_field( 'kss_delete_event' ); ?>
                    <input type="hidden" name="action"   value="kss_delete_event">
                    <input type="hidden" name="event_id" value="<?php echo (int)$event->id; ?>">
                    <button type="submit" class="button-link kss-delete-link"><?php esc_html_e( 'Vymazať', KSS_TEXT_DOMAIN ); ?></button>
                </form>
            </td>
        </tr>
    <?php endforeach;
}
?>
<div class="wrap kss-wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e( 'Podujatia', KSS_TEXT_DOMAIN ); ?></h1>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-ticketing&kss_action=edit' ) ); ?>" class="page-title-action">
        <?php esc_html_e( '+ Nové podujatie', KSS_TEXT_DOMAIN ); ?>
    </a>

    <?php if ( isset( $_GET['kss_saved'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Uložené.', KSS_TEXT_DOMAIN ); ?></p></div>
    <?php endif; ?>
    <?php if ( isset( $_GET['kss_deleted'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Vymazané.', KSS_TEXT_DOMAIN ); ?></p></div>
    <?php endif; ?>

    <div style="margin:16px 0">
        <input type="search" id="kss-event-search"
               placeholder="<?php esc_attr_e( 'Hľadať podujatie...', KSS_TEXT_DOMAIN ); ?>"
               style="width:300px;padding:6px 10px;font-size:14px">
        <span id="kss-search-count" style="margin-left:10px;color:#666;font-size:13px"></span>
    </div>

    <?php
    $thead = '<thead><tr>
        <th>' . esc_html__( 'Titul', KSS_TEXT_DOMAIN ) . '</th>
        <th>' . esc_html__( 'Master podujatie', KSS_TEXT_DOMAIN ) . '</th>
        <th>' . esc_html__( 'Dátum', KSS_TEXT_DOMAIN ) . '</th>
        <th>' . esc_html__( 'Priestor', KSS_TEXT_DOMAIN ) . '</th>
        <th>' . esc_html__( 'Stav', KSS_TEXT_DOMAIN ) . '</th>
        <th>' . esc_html__( 'Pokladňa', KSS_TEXT_DOMAIN ) . '</th>
        <th>' . esc_html__( 'Online', KSS_TEXT_DOMAIN ) . '</th>
        <th>' . esc_html__( 'Akcie', KSS_TEXT_DOMAIN ) . '</th>
    </tr></thead>';
    ?>

    <h2 class="kss-section-heading" style="margin-top:20px"><?php esc_html_e( 'Aktuálne a nadchádzajúce', KSS_TEXT_DOMAIN ); ?></h2>
    <table class="wp-list-table widefat fixed striped kss-table" id="kss-table-upcoming">
        <?php echo $thead; ?>
        <tbody><?php kss_render_event_rows( $events_upcoming, $master_ids ?? [], $event_titles ?? [] ); ?></tbody>
    </table>

    <h2 class="kss-section-heading" style="margin-top:32px"><?php esc_html_e( 'Minulé', KSS_TEXT_DOMAIN ); ?></h2>
    <table class="wp-list-table widefat fixed striped kss-table" id="kss-table-past">
        <?php echo $thead; ?>
        <tbody><?php kss_render_event_rows( $events_past, $master_ids ?? [], $event_titles ?? [] ); ?></tbody>
    </table>
</div>

<script>
(function() {
    var input = document.getElementById('kss-event-search');
    var counter = document.getElementById('kss-search-count');
    if (!input) return;

    input.addEventListener('input', function() {
        var q = this.value.toLowerCase().trim();
        var total = 0;

        ['kss-table-upcoming', 'kss-table-past'].forEach(function(tableId) {
            var table = document.getElementById(tableId);
            if (!table) return;
            var rows = table.querySelectorAll('tbody tr');
            var visible = 0;
            rows.forEach(function(row) {
                var text = row.textContent.toLowerCase();
                var match = !q || text.indexOf(q) !== -1;
                row.style.display = match ? '' : 'none';
                if (match) visible++;
            });
            total += visible;

            // Show/hide section heading based on visible rows.
            var heading = table.previousElementSibling;
            if (heading && heading.classList.contains('kss-section-heading')) {
                heading.style.display = (q && visible === 0) ? 'none' : '';
            }
        });

        counter.textContent = q ? ('Nájdených: ' + total) : '';
    });
})();
</script>
