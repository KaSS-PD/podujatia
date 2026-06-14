<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap kss-wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e( 'Priestory a sály', KSS_TEXT_DOMAIN ); ?></h1>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-venues&kss_action=edit_venue' ) ); ?>" class="page-title-action"><?php esc_html_e( '+ Nový priestor', KSS_TEXT_DOMAIN ); ?></a>
    <?php if ( isset( $_GET['kss_saved'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Uložené.', KSS_TEXT_DOMAIN ); ?></p></div>
    <?php endif; ?>
    <?php if ( isset( $_GET['kss_deleted'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Vymazané.', KSS_TEXT_DOMAIN ); ?></p></div>
    <?php endif; ?>

    <?php foreach ( $venues as $venue ) :
        $halls = KSS_DB::get_halls( (int)$venue->id );
    ?>
        <div class="kss-card kss-venue-card">
            <div class="kss-venue-header">
                <h3><?php echo esc_html( $venue->name ); ?></h3>
                <div class="kss-venue-actions">
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-venues&kss_action=edit_venue&venue_id=' . $venue->id ) ); ?>" class="button button-small"><?php esc_html_e( 'Upraviť priestor', KSS_TEXT_DOMAIN ); ?></a>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-venues&kss_action=edit_hall&venue_id=' . $venue->id ) ); ?>" class="button button-small"><?php esc_html_e( '+ Nová sála', KSS_TEXT_DOMAIN ); ?></a>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline"
                          onsubmit="return confirm('<?php esc_attr_e( 'Vymazať priestor aj so všetkými sálami?', KSS_TEXT_DOMAIN ); ?>')">
                        <?php wp_nonce_field( 'kss_delete_venue' ); ?>
                        <input type="hidden" name="action"   value="kss_delete_venue">
                        <input type="hidden" name="venue_id" value="<?php echo (int)$venue->id; ?>">
                        <button type="submit" class="button button-small kss-delete-link"><?php esc_html_e( 'Vymazať priestor', KSS_TEXT_DOMAIN ); ?></button>
                    </form>
                </div>
            </div>
            <table class="widefat striped" style="margin-top:8px">
                <thead><tr>
                    <th><?php esc_html_e( 'Sála', KSS_TEXT_DOMAIN ); ?></th>
                    <th><?php esc_html_e( 'Kapacita', KSS_TEXT_DOMAIN ); ?></th>
                    <th><?php esc_html_e( 'Typ', KSS_TEXT_DOMAIN ); ?></th>
                    <th><?php esc_html_e( 'Akcie', KSS_TEXT_DOMAIN ); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ( $halls as $hall ) : ?>
                    <tr>
                        <td><?php echo esc_html( $hall->name ); ?></td>
                        <td><?php echo (int)$hall->capacity; ?></td>
                        <td><?php echo esc_html( $hall->layout_type ); ?></td>
                        <td>
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-venues&kss_action=edit_hall&hall_id=' . $hall->id . '&venue_id=' . $venue->id ) ); ?>"><?php esc_html_e( 'Upraviť', KSS_TEXT_DOMAIN ); ?></a>
                            &nbsp;|&nbsp;
                            <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-seat-map-editor&hall_id=' . $hall->id ) ); ?>"><?php esc_html_e( 'Upraviť miesta', KSS_TEXT_DOMAIN ); ?></a>
                            &nbsp;|&nbsp;
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
                                <?php wp_nonce_field( 'kss_duplicate_hall' ); ?>
                                <input type="hidden" name="action"  value="kss_duplicate_hall">
                                <input type="hidden" name="hall_id" value="<?php echo (int)$hall->id; ?>">
                                <button type="submit" class="button-link"><?php esc_html_e( 'Duplikovať', KSS_TEXT_DOMAIN ); ?></button>
                            </form>
                            &nbsp;|&nbsp;
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline"
                                  onsubmit="return confirm('<?php esc_attr_e( 'Vymazať sálu aj so všetkými sedadlami?', KSS_TEXT_DOMAIN ); ?>')">
                                <?php wp_nonce_field( 'kss_delete_hall' ); ?>
                                <input type="hidden" name="action"  value="kss_delete_hall">
                                <input type="hidden" name="hall_id" value="<?php echo (int)$hall->id; ?>">
                                <button type="submit" class="button-link kss-delete-link"><?php esc_html_e( 'Vymazať', KSS_TEXT_DOMAIN ); ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ( empty( $halls ) ) : ?>
                    <tr><td colspan="4"><?php esc_html_e( 'Žiadne sály.', KSS_TEXT_DOMAIN ); ?></td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php endforeach; ?>
</div>
