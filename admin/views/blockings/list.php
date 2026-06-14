<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap kss-wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e( 'Blokovania', KSS_TEXT_DOMAIN ); ?></h1>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-blockings&kss_action=edit' ) ); ?>" class="page-title-action"><?php esc_html_e( '+ Nové blokovanie', KSS_TEXT_DOMAIN ); ?></a>
    <?php if ( isset( $_GET['kss_saved'] ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Uložené.', KSS_TEXT_DOMAIN ); ?></p></div><?php endif; ?>

    <table class="wp-list-table widefat fixed striped kss-table">
        <thead>
            <tr>
                <th><?php esc_html_e( 'Názov', KSS_TEXT_DOMAIN ); ?></th>
                <th><?php esc_html_e( 'Sála', KSS_TEXT_DOMAIN ); ?></th>
                <th><?php esc_html_e( 'Blok. miest', KSS_TEXT_DOMAIN ); ?></th>
                <th><?php esc_html_e( 'Akcie', KSS_TEXT_DOMAIN ); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ( $blockings as $b ) :
            $hall = KSS_DB::get_hall( (int)$b->hall_id );
            $cnt  = count( KSS_Blocking::get_seat_ids( (int)$b->id ) );
        ?>
            <tr>
                <td><?php echo esc_html( $b->name ); ?></td>
                <td><?php echo $hall ? esc_html( $hall->name ) : '–'; ?></td>
                <td><?php echo $cnt; ?></td>
                <td>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-blockings&kss_action=edit&blocking_id=' . $b->id ) ); ?>"><?php esc_html_e( 'Upraviť', KSS_TEXT_DOMAIN ); ?></a>
                    &nbsp;|&nbsp;
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php esc_attr_e( 'Vymazať blokovanie?', KSS_TEXT_DOMAIN ); ?>')">
                        <?php wp_nonce_field( 'kss_delete_blocking' ); ?>
                        <input type="hidden" name="action"      value="kss_delete_blocking">
                        <input type="hidden" name="blocking_id" value="<?php echo (int)$b->id; ?>">
                        <button type="submit" class="button-link kss-delete-link"><?php esc_html_e( 'Vymazať', KSS_TEXT_DOMAIN ); ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if ( empty( $blockings ) ) : ?>
            <tr><td colspan="4"><?php esc_html_e( 'Žiadne blokovania.', KSS_TEXT_DOMAIN ); ?></td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
