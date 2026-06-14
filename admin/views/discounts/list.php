<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap kss-wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e( 'Zľavy', KSS_TEXT_DOMAIN ); ?></h1>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-discounts&kss_action=edit' ) ); ?>" class="page-title-action"><?php esc_html_e( '+ Nová zľava', KSS_TEXT_DOMAIN ); ?></a>
    <?php if ( isset( $_GET['kss_saved'] ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Uložené.', KSS_TEXT_DOMAIN ); ?></p></div><?php endif; ?>

    <table class="wp-list-table widefat fixed striped kss-table">
        <thead>
            <tr>
                <th><?php esc_html_e( 'Názov', KSS_TEXT_DOMAIN ); ?></th>
                <th><?php esc_html_e( 'Typ', KSS_TEXT_DOMAIN ); ?></th>
                <th><?php esc_html_e( 'Hodnota', KSS_TEXT_DOMAIN ); ?></th>
                <th><?php esc_html_e( 'Aktívna', KSS_TEXT_DOMAIN ); ?></th>
                <th><?php esc_html_e( 'Poradie', KSS_TEXT_DOMAIN ); ?></th>
                <th><?php esc_html_e( 'Akcie', KSS_TEXT_DOMAIN ); ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ( $discounts as $d ) : ?>
            <tr>
                <td><?php echo esc_html( $d->name ); ?></td>
                <td><?php echo esc_html( $d->type ); ?></td>
                <td><?php echo $d->type === 'zero' ? '—' : esc_html( $d->value ) . ( $d->type === 'percent' ? '%' : ' €' ); ?></td>
                <td><?php echo $d->active ? '✔' : '–'; ?></td>
                <td><?php echo (int)$d->sort_order; ?></td>
                <td>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-discounts&kss_action=edit&discount_id=' . $d->id ) ); ?>"><?php esc_html_e( 'Upraviť', KSS_TEXT_DOMAIN ); ?></a>
                    &nbsp;|&nbsp;
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php esc_attr_e( 'Vymazať zľavu?', KSS_TEXT_DOMAIN ); ?>')">
                        <?php wp_nonce_field( 'kss_delete_discount' ); ?>
                        <input type="hidden" name="action"      value="kss_delete_discount">
                        <input type="hidden" name="discount_id" value="<?php echo (int)$d->id; ?>">
                        <button type="submit" class="button-link kss-delete-link"><?php esc_html_e( 'Vymazať', KSS_TEXT_DOMAIN ); ?></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
