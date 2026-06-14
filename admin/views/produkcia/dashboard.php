<?php defined( 'ABSPATH' ) || exit;
$kss_prod_base = KSS_Prod_Admin::base_url();
?>
<div class="wrap kss-wrap kss-prod-wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e( 'Produkcia', KSS_TEXT_DOMAIN ); ?></h1>
    <?php if ( current_user_can( 'kss_manage' ) ) : ?>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-produkcia&kss_action=nastavenia' ) ); ?>" class="page-title-action">
            <?php esc_html_e( 'Nastavenia produkcie', KSS_TEXT_DOMAIN ); ?>
        </a>
    <?php endif; ?>

    <p class="description"><?php esc_html_e( 'Nadchádzajúce podujatia (vrátane konceptov) a stav ich produkčnej prípravy.', KSS_TEXT_DOMAIN ); ?></p>

    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th style="width:36px"></th>
                <th><?php esc_html_e( 'Podujatie', KSS_TEXT_DOMAIN ); ?></th>
                <th style="width:120px"><?php esc_html_e( 'Dátum', KSS_TEXT_DOMAIN ); ?></th>
                <th style="width:90px"><?php esc_html_e( 'Stav', KSS_TEXT_DOMAIN ); ?></th>
                <th style="width:130px"><?php esc_html_e( 'Otvorené úlohy', KSS_TEXT_DOMAIN ); ?></th>
                <th style="width:220px"><?php esc_html_e( 'Podklady', KSS_TEXT_DOMAIN ); ?></th>
                <th style="width:110px"><?php esc_html_e( 'Pripomienky', KSS_TEXT_DOMAIN ); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if ( empty( $events ) ) : ?>
                <tr><td colspan="7"><em><?php esc_html_e( 'Žiadne nadchádzajúce podujatia.', KSS_TEXT_DOMAIN ); ?></em></td></tr>
            <?php endif; ?>
            <?php foreach ( $events as $event ) :
                $card_url = add_query_arg( [ 'kss_action' => 'karta', 'event_id' => (int) $event->id ], $kss_prod_base );
                $light_title = [
                    'green'  => __( 'Všetko v termíne', KSS_TEXT_DOMAIN ),
                    'orange' => __( 'Deadline do 3 dní', KSS_TEXT_DOMAIN ),
                    'red'    => __( 'Po termíne', KSS_TEXT_DOMAIN ),
                ][ $event->prod_light ];
            ?>
                <tr>
                    <td><span class="kss-prod-light kss-prod-light--<?php echo esc_attr( $event->prod_light ); ?>" title="<?php echo esc_attr( $light_title ); ?>"></span></td>
                    <td>
                        <strong><a href="<?php echo esc_url( $card_url ); ?>"><?php echo esc_html( $event->title ); ?></a></strong>
                    </td>
                    <td><?php echo esc_html( date_i18n( 'd.m.Y', strtotime( $event->date_start ) ) ); ?></td>
                    <td><span class="kss-badge kss-badge--<?php echo esc_attr( $event->status ); ?>"><?php echo esc_html( $event->status ); ?></span></td>
                    <td>
                        <?php echo (int) $event->open_tasks; ?>
                        <?php if ( $event->overdue_tasks ) : ?>
                            <span class="kss-prod-overdue"><?php printf( esc_html__( '(%d po termíne)', KSS_TEXT_DOMAIN ), (int) $event->overdue_tasks ); ?></span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span title="<?php esc_attr_e( 'Čaká na podklad', KSS_TEXT_DOMAIN ); ?>">⏳ <?php echo (int) $event->slots_waiting; ?></span>
                        &nbsp; <span title="<?php esc_attr_e( 'Pripomienkovanie', KSS_TEXT_DOMAIN ); ?>">👁 <?php echo (int) $event->slots_review; ?></span>
                        &nbsp; <span title="<?php esc_attr_e( 'Finál', KSS_TEXT_DOMAIN ); ?>">✔ <?php echo (int) $event->slots_final; ?></span>
                        <?php if ( $event->overdue_waiting_slots ) : ?>
                            <span class="kss-prod-overdue"><?php printf( esc_html__( '(%d po termíne)', KSS_TEXT_DOMAIN ), (int) $event->overdue_waiting_slots ); ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo (int) $event->comments_count; ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
