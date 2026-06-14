<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap kss-wrap">
    <h1><?php echo $hall ? esc_html__( 'Upraviť sálu', KSS_TEXT_DOMAIN ) : esc_html__( 'Nová sála', KSS_TEXT_DOMAIN ); ?></h1>
    <?php if ( $venue ) : ?>
        <p><?php printf( esc_html__( 'Priestor: %s', KSS_TEXT_DOMAIN ), '<strong>' . esc_html( $venue->name ) . '</strong>' ); ?></p>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'kss_save_hall' ); ?>
        <input type="hidden" name="action"    value="kss_save_hall">
        <input type="hidden" name="hall_id"   value="<?php echo $hall  ? (int)$hall->id  : 0; ?>">
        <input type="hidden" name="venue_id"  value="<?php echo $venue ? (int)$venue->id : 0; ?>">
        <table class="form-table">
            <tr>
                <th><label for="name"><?php esc_html_e( 'Názov sály', KSS_TEXT_DOMAIN ); ?></label></th>
                <td><input type="text" name="name" id="name" class="regular-text" value="<?php echo esc_attr( $hall->name ?? '' ); ?>" required></td>
            </tr>
            <tr>
                <th><label for="capacity"><?php esc_html_e( 'Kapacita', KSS_TEXT_DOMAIN ); ?></label></th>
                <td><input type="number" name="capacity" id="capacity" value="<?php echo (int)( $hall->capacity ?? 0 ); ?>" min="0" class="small-text"></td>
            </tr>
            <tr>
                <th><label for="layout_type"><?php esc_html_e( 'Typ usporiadania', KSS_TEXT_DOMAIN ); ?></label></th>
                <td>
                    <select name="layout_type" id="layout_type">
                        <option value="numbered"   <?php selected( $hall->layout_type ?? 'numbered', 'numbered' ); ?>><?php esc_html_e( 'Číslované', KSS_TEXT_DOMAIN ); ?></option>
                        <option value="unnumbered" <?php selected( $hall->layout_type ?? '',         'unnumbered' ); ?>><?php esc_html_e( 'Nečíslované', KSS_TEXT_DOMAIN ); ?></option>
                    </select>
                </td>
            </tr>
        </table>
        <p class="submit">
            <button type="submit" class="button button-primary"><?php esc_html_e( 'Uložiť sálu', KSS_TEXT_DOMAIN ); ?></button>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-venues' ) ); ?>" class="button"><?php esc_html_e( 'Späť', KSS_TEXT_DOMAIN ); ?></a>
        </p>
    </form>
</div>
