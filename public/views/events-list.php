<?php defined( 'ABSPATH' ) || exit;
$events = KSS_Event::get_all( [ 'is_online' => true, 'status' => 'active' ] );
?>
<div class="kss-events-list">
    <?php if ( empty( $events ) ) : ?>
        <p class="kss-no-events"><?php esc_html_e( 'Momentálne nie sú dostupné žiadne podujatia.', KSS_TEXT_DOMAIN ); ?></p>
    <?php endif; ?>

    <div class="kss-events-grid">
    <?php foreach ( $events as $event ) :
        if ( ! KSS_Event::is_online_open( $event ) ) continue;
        $cover_url = $event->cover_image_id ? wp_get_attachment_image_url( (int)$event->cover_image_id, 'medium' ) : '';
        $available = KSS_Event::available_online( $event );
        $event_url = add_query_arg( 'event_id', $event->id, get_permalink() );
    ?>
        <div class="kss-event-card">
            <?php if ( $cover_url ) : ?>
                <a href="<?php echo esc_url( $event_url ); ?>">
                    <img class="kss-event-cover" src="<?php echo esc_url( $cover_url ); ?>" alt="<?php echo esc_attr( $event->title ); ?>">
                </a>
            <?php endif; ?>
            <div class="kss-event-card-body">
                <h3 class="kss-event-title">
                    <a href="<?php echo esc_url( $event_url ); ?>"><?php echo esc_html( $event->title ); ?></a>
                </h3>
                <p class="kss-event-meta">
                    <?php echo esc_html( date_i18n( 'd. F Y, H:i', strtotime( $event->date_start . ' ' . $event->time_start ) ) ); ?>
                </p>
                <p class="kss-event-venue"><?php echo esc_html( $event->venue_name . ' / ' . $event->hall_name ); ?></p>
                <p class="kss-event-avail">
                    <?php if ( $available > 0 ) : ?>
                        <span class="kss-avail-ok"><?php printf( esc_html__( 'Voľné miesta: %d', KSS_TEXT_DOMAIN ), $available ); ?></span>
                    <?php else : ?>
                        <span class="kss-avail-out"><?php esc_html_e( 'Vypredané', KSS_TEXT_DOMAIN ); ?></span>
                    <?php endif; ?>
                </p>
                <a href="<?php echo esc_url( $event_url ); ?>" class="kss-btn kss-btn-primary"><?php esc_html_e( 'Kúpiť vstupenku', KSS_TEXT_DOMAIN ); ?></a>
            </div>
        </div>
    <?php endforeach; ?>
    </div>
</div>
