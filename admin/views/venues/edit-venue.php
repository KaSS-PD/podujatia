<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap kss-wrap">
    <h1><?php echo $venue ? esc_html__( 'Upraviť priestor', KSS_TEXT_DOMAIN ) : esc_html__( 'Nový priestor', KSS_TEXT_DOMAIN ); ?></h1>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'kss_save_venue' ); ?>
        <input type="hidden" name="action"   value="kss_save_venue">
        <input type="hidden" name="venue_id" value="<?php echo $venue ? (int)$venue->id : 0; ?>">
        <table class="form-table">
            <tr>
                <th><label for="name"><?php esc_html_e( 'Názov', KSS_TEXT_DOMAIN ); ?></label></th>
                <td><input type="text" name="name" id="name" class="regular-text" value="<?php echo esc_attr( $venue->name ?? '' ); ?>" required></td>
            </tr>
            <tr>
                <th><label for="type"><?php esc_html_e( 'Typ', KSS_TEXT_DOMAIN ); ?></label></th>
                <td><input type="text" name="type" id="type" class="regular-text" value="<?php echo esc_attr( $venue->type ?? '' ); ?>"></td>
            </tr>
            <tr>
                <th><label for="address"><?php esc_html_e( 'Adresa', KSS_TEXT_DOMAIN ); ?></label></th>
                <td><textarea name="address" id="address" rows="3" class="regular-text"><?php echo esc_textarea( $venue->address ?? '' ); ?></textarea></td>
            </tr>
            <tr>
                <th><label for="notes"><?php esc_html_e( 'Poznámky', KSS_TEXT_DOMAIN ); ?></label></th>
                <td><textarea name="notes" id="notes" rows="3" class="regular-text"><?php echo esc_textarea( $venue->notes ?? '' ); ?></textarea></td>
            </tr>
        </table>
        <p class="submit">
            <button type="submit" class="button button-primary"><?php esc_html_e( 'Uložiť', KSS_TEXT_DOMAIN ); ?></button>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-venues' ) ); ?>" class="button"><?php esc_html_e( 'Späť', KSS_TEXT_DOMAIN ); ?></a>
        </p>
    </form>
</div>
