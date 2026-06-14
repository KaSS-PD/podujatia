<?php defined( 'ABSPATH' ) || exit; ?>
<div class="wrap kss-wrap kss-prod-wrap">
    <h1 class="wp-heading-inline"><?php esc_html_e( 'Nastavenia produkcie', KSS_TEXT_DOMAIN ); ?></h1>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-produkcia' ) ); ?>" class="page-title-action">← <?php esc_html_e( 'Nástenka', KSS_TEXT_DOMAIN ); ?></a>

    <?php if ( isset( $_GET['kss_saved'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Uložené.', KSS_TEXT_DOMAIN ); ?></p></div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php wp_nonce_field( 'kss_prod_save_settings' ); ?>
        <input type="hidden" name="action" value="kss_prod_save_settings">

        <div class="kss-card kss-prod-card">
            <h2><?php esc_html_e( 'Šablóna checklistu', KSS_TEXT_DOMAIN ); ?></h2>
            <p class="description"><?php esc_html_e( 'Kroky sa pri vytvorení nového podujatia vygenerujú s deadlinom posunutým o uvedený počet dní pred dátumom podujatia.', KSS_TEXT_DOMAIN ); ?></p>
            <table class="widefat striped" id="kss-prod-steps">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Názov kroku', KSS_TEXT_DOMAIN ); ?></th>
                        <th style="width:160px"><?php esc_html_e( 'Dní pred podujatím', KSS_TEXT_DOMAIN ); ?></th>
                        <th style="width:220px"><?php esc_html_e( 'Default zodpovedný', KSS_TEXT_DOMAIN ); ?></th>
                        <th style="width:60px"></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $settings['checklist_template'] as $step ) : ?>
                    <tr>
                        <td><input type="text" name="step_title[]" value="<?php echo esc_attr( $step['title'] ); ?>" class="large-text"></td>
                        <td><input type="number" name="step_offset[]" value="<?php echo (int) $step['offset']; ?>" min="0" style="width:80px"></td>
                        <td>
                            <select name="step_assignee[]">
                                <option value="0"><?php esc_html_e( '– Nikto –', KSS_TEXT_DOMAIN ); ?></option>
                                <?php foreach ( $team as $u ) : ?>
                                    <option value="<?php echo (int) $u->ID; ?>" <?php selected( (int) ( $step['assignee'] ?? 0 ), (int) $u->ID ); ?>><?php echo esc_html( $u->display_name ); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td><button type="button" class="button-link kss-delete-link kss-prod-row-remove">✕</button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p><button type="button" class="button" id="kss-prod-add-step"><?php esc_html_e( '+ Pridať krok', KSS_TEXT_DOMAIN ); ?></button></p>
        </div>

        <div class="kss-card kss-prod-card">
            <h2><?php esc_html_e( 'Šablóna podkladov (slotov)', KSS_TEXT_DOMAIN ); ?></h2>
            <p class="description"><?php esc_html_e( 'Tieto sloty sa vytvoria automaticky pri každom novom podujatí.', KSS_TEXT_DOMAIN ); ?></p>
            <table class="widefat striped" id="kss-prod-slots">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'Názov', KSS_TEXT_DOMAIN ); ?></th>
                        <th style="width:200px"><?php esc_html_e( 'Druh', KSS_TEXT_DOMAIN ); ?></th>
                        <th style="width:140px"><?php esc_html_e( 'Typ', KSS_TEXT_DOMAIN ); ?></th>
                        <th style="width:60px"></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ( $settings['slot_template'] as $slot ) : ?>
                    <tr>
                        <td><input type="text" name="slot_title[]" value="<?php echo esc_attr( $slot['title'] ); ?>" class="large-text"></td>
                        <td>
                            <select name="slot_kind[]">
                                <option value="other"  <?php selected( $slot['kind'], 'other' ); ?>><?php esc_html_e( 'Bežný podklad', KSS_TEXT_DOMAIN ); ?></option>
                                <option value="poster" <?php selected( $slot['kind'], 'poster' ); ?>><?php esc_html_e( 'Plagát podujatia', KSS_TEXT_DOMAIN ); ?></option>
                                <option value="cover"  <?php selected( $slot['kind'], 'cover' ); ?>><?php esc_html_e( 'Náhľad 1:1 podujatia', KSS_TEXT_DOMAIN ); ?></option>
                            </select>
                        </td>
                        <td>
                            <select name="slot_type[]">
                                <option value="file" <?php selected( $slot['type'], 'file' ); ?>><?php esc_html_e( 'Súbor', KSS_TEXT_DOMAIN ); ?></option>
                                <option value="text" <?php selected( $slot['type'], 'text' ); ?>><?php esc_html_e( 'Text', KSS_TEXT_DOMAIN ); ?></option>
                            </select>
                        </td>
                        <td><button type="button" class="button-link kss-delete-link kss-prod-row-remove">✕</button></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <p><button type="button" class="button" id="kss-prod-add-slot-row"><?php esc_html_e( '+ Pridať slot', KSS_TEXT_DOMAIN ); ?></button></p>
        </div>

        <div class="kss-card kss-prod-card">
            <h2><?php esc_html_e( 'Denný súhrn (digest)', KSS_TEXT_DOMAIN ); ?></h2>
            <table class="form-table">
                <tr>
                    <th><?php esc_html_e( 'Posielať denný súhrn', KSS_TEXT_DOMAIN ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="digest_enabled" <?php checked( ! empty( $settings['digest_enabled'] ) ); ?>>
                            <?php esc_html_e( 'Každé ráno poslať každému členovi tímu súhrn jeho úloh a podkladov po termíne.', KSS_TEXT_DOMAIN ); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th><label for="digest_time"><?php esc_html_e( 'Čas odoslania', KSS_TEXT_DOMAIN ); ?></label></th>
                    <td><input type="time" name="digest_time" id="digest_time" value="<?php echo esc_attr( $settings['digest_time'] ); ?>"></td>
                </tr>
            </table>
        </div>

        <p><button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Uložiť nastavenia', KSS_TEXT_DOMAIN ); ?></button></p>
    </form>
</div>
