<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap kss-wrap">
    <h1><?php echo $discount ? esc_html__( 'Upraviť zľavu', KSS_TEXT_DOMAIN ) : esc_html__( 'Nová zľava', KSS_TEXT_DOMAIN ); ?></h1>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'kss_save_discount' ); ?>
        <input type="hidden" name="action"      value="kss_save_discount">
        <input type="hidden" name="discount_id" value="<?php echo $discount ? (int)$discount->id : 0; ?>">
        <table class="form-table">
            <tr>
                <th><label for="name"><?php esc_html_e( 'Názov', KSS_TEXT_DOMAIN ); ?></label></th>
                <td><input type="text" name="name" id="name" class="regular-text" value="<?php echo esc_attr( $discount->name ?? '' ); ?>" required></td>
            </tr>
            <tr>
                <th><label for="type"><?php esc_html_e( 'Typ', KSS_TEXT_DOMAIN ); ?></label></th>
                <td>
                    <select name="type" id="kss-discount-type">
                        <option value="percent" <?php selected( $discount->type ?? '', 'percent' ); ?>><?php esc_html_e( 'Percento (%)', KSS_TEXT_DOMAIN ); ?></option>
                        <option value="fixed"   <?php selected( $discount->type ?? '', 'fixed' ); ?>><?php esc_html_e( 'Fixná suma (€)', KSS_TEXT_DOMAIN ); ?></option>
                        <option value="zero"    <?php selected( $discount->type ?? '', 'zero' ); ?>><?php esc_html_e( 'Nula (zadarmo)', KSS_TEXT_DOMAIN ); ?></option>
                    </select>
                </td>
            </tr>
            <tr id="kss-discount-value-row">
                <th><label for="value"><?php esc_html_e( 'Hodnota', KSS_TEXT_DOMAIN ); ?></label></th>
                <td><input type="number" name="value" id="value" class="small-text" step="0.01" min="0" value="<?php echo esc_attr( $discount->value ?? 0 ); ?>"></td>
            </tr>
            <tr>
                <th><?php esc_html_e( 'Aktívna', KSS_TEXT_DOMAIN ); ?></th>
                <td><label><input type="checkbox" name="active" value="1" <?php checked( $discount->active ?? 1 ); ?>><?php esc_html_e( 'Áno', KSS_TEXT_DOMAIN ); ?></label></td>
            </tr>
            <tr>
                <th><label for="sort_order"><?php esc_html_e( 'Poradie', KSS_TEXT_DOMAIN ); ?></label></th>
                <td><input type="number" name="sort_order" id="sort_order" class="small-text" value="<?php echo (int)( $discount->sort_order ?? 0 ); ?>"></td>
            </tr>
        </table>
        <p class="submit">
            <button type="submit" class="button button-primary"><?php esc_html_e( 'Uložiť', KSS_TEXT_DOMAIN ); ?></button>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-discounts' ) ); ?>" class="button"><?php esc_html_e( 'Späť', KSS_TEXT_DOMAIN ); ?></a>
        </p>
    </form>
</div>
<script>
(function($){
    function toggleValue(){
        $('#kss-discount-value-row').toggle( $('#kss-discount-type').val() !== 'zero' );
    }
    $('#kss-discount-type').on('change', toggleValue);
    toggleValue();
})(jQuery);
</script>
