<?php defined( 'ABSPATH' ) || exit;

$event_id      = (int) $event->id;
$kss_prod_base = KSS_Prod_Admin::base_url();
$kss_prod_self = add_query_arg( [ 'kss_action' => 'karta', 'event_id' => $event_id ], $kss_prod_base );
// Hidden input echoed inside every admin-post form so the handler redirects back here.
$redirect_field = function () use ( $kss_prod_self ): void {
    echo '<input type="hidden" name="kss_redirect" value="' . esc_attr( $kss_prod_self ) . '">';
};
$user_name = function ( $user_id ) use ( $team ): string {
    foreach ( $team as $u ) {
        if ( (int) $u->ID === (int) $user_id ) return $u->display_name;
    }
    $u = $user_id ? get_userdata( (int) $user_id ) : null;
    return $u ? $u->display_name : '–';
};
$assignee_select = function ( string $name, $selected = 0 ) use ( $team ): void {
    echo '<select name="' . esc_attr( $name ) . '">';
    echo '<option value="0">' . esc_html__( '– Bez zodpovedného –', KSS_TEXT_DOMAIN ) . '</option>';
    foreach ( $team as $u ) {
        printf(
            '<option value="%d" %s>%s</option>',
            (int) $u->ID,
            selected( (int) $selected, (int) $u->ID, false ),
            esc_html( $u->display_name )
        );
    }
    echo '</select>';
};
$today = current_time( 'Y-m-d' );

$status_labels = [
    'waiting' => __( 'Čaká na podklad', KSS_TEXT_DOMAIN ),
    'review'  => __( 'Pripomienkovanie', KSS_TEXT_DOMAIN ),
    'final'   => __( 'Finál', KSS_TEXT_DOMAIN ),
];

// Comments grouped: general vs. per asset.
$general_comments = [];
$asset_comments   = [];
foreach ( $comments as $c ) {
    if ( $c->asset_id ) {
        $asset_comments[ (int) $c->asset_id ][] = $c;
    } else {
        $general_comments[] = $c;
    }
}
?>
<div class="wrap kss-wrap kss-prod-wrap">
    <h1 class="wp-heading-inline">
        <?php esc_html_e( 'Produkcia:', KSS_TEXT_DOMAIN ); ?> <?php echo esc_html( $event->title ); ?>
    </h1>
    <a href="<?php echo esc_url( $kss_prod_base ); ?>" class="page-title-action">← <?php esc_html_e( 'Nástenka', KSS_TEXT_DOMAIN ); ?></a>
    <?php if ( current_user_can( 'kss_manage' ) ) : ?>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=kss-ticketing&kss_action=edit&event_id=' . $event_id ) ); ?>" class="page-title-action"><?php esc_html_e( 'Upraviť podujatie', KSS_TEXT_DOMAIN ); ?></a>
    <?php endif; ?>

    <p class="description">
        <?php echo esc_html( date_i18n( 'd.m.Y H:i', strtotime( $event->date_start . ' ' . $event->time_start ) ) ); ?>
        · <span class="kss-badge kss-badge--<?php echo esc_attr( $event->status ); ?>"><?php echo esc_html( $event->status ); ?></span>
    </p>

    <?php if ( isset( $_GET['kss_saved'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Uložené.', KSS_TEXT_DOMAIN ); ?></p></div>
    <?php endif; ?>
    <?php if ( isset( $_GET['kss_deleted'] ) ) : ?>
        <div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Vymazané.', KSS_TEXT_DOMAIN ); ?></p></div>
    <?php endif; ?>

    <?php if ( $date_changed ) : ?>
        <div class="notice notice-warning">
            <p>
                <?php printf(
                    esc_html__( 'Dátum podujatia sa zmenil (%1$s → %2$s) — prepočítať deadliny produkcie? Hotové úlohy ostanú bez zmeny.', KSS_TEXT_DOMAIN ),
                    esc_html( date_i18n( 'd.m.Y', strtotime( $date_changed ) ) ),
                    esc_html( date_i18n( 'd.m.Y', strtotime( $event->date_start ) ) )
                ); ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;margin-left:10px">
                    <?php wp_nonce_field( 'kss_prod_recalc_deadlines' ); $redirect_field(); ?>
                    <input type="hidden" name="action"   value="kss_prod_recalc_deadlines">
                    <input type="hidden" name="event_id" value="<?php echo $event_id; ?>">
                    <button type="submit" class="button button-small"><?php esc_html_e( 'Prepočítať deadliny', KSS_TEXT_DOMAIN ); ?></button>
                </form>
            </p>
        </div>
    <?php endif; ?>

    <!-- ================= a) Checklist ================= -->
    <div class="kss-card kss-prod-card">
        <h2><?php esc_html_e( 'Checklist', KSS_TEXT_DOMAIN ); ?></h2>

        <table class="widefat striped kss-prod-tasks">
            <thead>
                <tr>
                    <th style="width:30px"></th>
                    <th><?php esc_html_e( 'Úloha', KSS_TEXT_DOMAIN ); ?></th>
                    <th style="width:120px"><?php esc_html_e( 'Termín', KSS_TEXT_DOMAIN ); ?></th>
                    <th style="width:160px"><?php esc_html_e( 'Zodpovedný', KSS_TEXT_DOMAIN ); ?></th>
                    <th style="width:160px"><?php esc_html_e( 'Hotovo', KSS_TEXT_DOMAIN ); ?></th>
                    <th style="width:130px"></th>
                </tr>
            </thead>
            <tbody>
            <?php if ( empty( $tasks ) ) : ?>
                <tr><td colspan="6"><em><?php esc_html_e( 'Žiadne úlohy.', KSS_TEXT_DOMAIN ); ?></em></td></tr>
            <?php endif; ?>
            <?php foreach ( $tasks as $task ) :
                $overdue = ! $task->is_done && $task->deadline && $task->deadline < $today;
            ?>
                <tr class="<?php echo $task->is_done ? 'kss-prod-task--done' : ''; ?>">
                    <td>
                        <input type="checkbox" class="kss-prod-task-toggle" data-task-id="<?php echo (int) $task->id; ?>" <?php checked( (bool) $task->is_done ); ?>>
                    </td>
                    <td class="kss-prod-task-title"><?php echo esc_html( $task->title ); ?></td>
                    <td class="<?php echo $overdue ? 'kss-prod-overdue' : ''; ?>">
                        <?php echo $task->deadline ? esc_html( date_i18n( 'd.m.Y', strtotime( $task->deadline ) ) ) : '–'; ?>
                    </td>
                    <td><?php echo esc_html( $task->assignee_user_id ? $user_name( $task->assignee_user_id ) : '–' ); ?></td>
                    <td>
                        <?php if ( $task->is_done && $task->done_at ) :
                            printf(
                                '%s · %s',
                                esc_html( date_i18n( 'd.m.', strtotime( $task->done_at ) ) ),
                                esc_html( $user_name( $task->done_by ) )
                            );
                        endif; ?>
                    </td>
                    <td>
                        <button type="button" class="button-link kss-prod-task-edit"
                                data-task-id="<?php echo (int) $task->id; ?>"
                                data-title="<?php echo esc_attr( $task->title ); ?>"
                                data-deadline="<?php echo esc_attr( $task->deadline ?? '' ); ?>"
                                data-assignee="<?php echo (int) $task->assignee_user_id; ?>"><?php esc_html_e( 'Upraviť', KSS_TEXT_DOMAIN ); ?></button>
                        &nbsp;|&nbsp;
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php esc_attr_e( 'Vymazať úlohu?', KSS_TEXT_DOMAIN ); ?>')">
                            <?php wp_nonce_field( 'kss_prod_delete_task' ); $redirect_field(); ?>
                            <input type="hidden" name="action"  value="kss_prod_delete_task">
                            <input type="hidden" name="task_id" value="<?php echo (int) $task->id; ?>">
                            <button type="submit" class="button-link kss-delete-link"><?php esc_html_e( 'Vymazať', KSS_TEXT_DOMAIN ); ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>

        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kss-prod-inline-form" id="kss-prod-task-form">
            <?php wp_nonce_field( 'kss_prod_save_task' ); $redirect_field(); ?>
            <input type="hidden" name="action"   value="kss_prod_save_task">
            <input type="hidden" name="event_id" value="<?php echo $event_id; ?>">
            <input type="hidden" name="task_id"  value="0" id="kss-prod-task-id">
            <input type="text" name="title" id="kss-prod-task-title" placeholder="<?php esc_attr_e( 'Nová úloha…', KSS_TEXT_DOMAIN ); ?>" class="regular-text" required>
            <input type="date" name="deadline" id="kss-prod-task-deadline">
            <span id="kss-prod-task-assignee-wrap"><?php $assignee_select( 'assignee_user_id' ); ?></span>
            <button type="submit" class="button button-primary" id="kss-prod-task-submit" data-save-label="<?php esc_attr_e( 'Uložiť úlohu', KSS_TEXT_DOMAIN ); ?>" data-add-label="<?php esc_attr_e( '+ Pridať úlohu', KSS_TEXT_DOMAIN ); ?>"><?php esc_html_e( '+ Pridať úlohu', KSS_TEXT_DOMAIN ); ?></button>
            <button type="button" class="button" id="kss-prod-task-cancel" style="display:none"><?php esc_html_e( 'Zrušiť úpravu', KSS_TEXT_DOMAIN ); ?></button>
        </form>
    </div>

    <!-- ================= b) Podklady (sloty) ================= -->
    <div class="kss-card kss-prod-card">
        <h2><?php esc_html_e( 'Podklady', KSS_TEXT_DOMAIN ); ?></h2>

        <?php foreach ( $assets as $asset ) :
            $asset_id  = (int) $asset->id;
            $versions  = $asset->type === 'file' ? KSS_Prod::get_versions( $asset_id ) : [];
            $latest    = $versions[0] ?? null;
            $overdue   = $asset->status !== 'final' && $asset->deadline && $asset->deadline < $today;
        ?>
            <div class="kss-prod-slot kss-prod-slot--<?php echo esc_attr( $asset->status ); ?>">
                <div class="kss-prod-slot-head">
                    <h3>
                        <?php echo esc_html( $asset->title ); ?>
                        <span class="kss-prod-slot-status kss-prod-slot-status--<?php echo esc_attr( $asset->status ); ?>">
                            <?php echo esc_html( $status_labels[ $asset->status ] ); ?>
                        </span>
                        <?php if ( $asset->asset_kind !== 'other' ) : ?>
                            <span class="kss-prod-slot-kind"><?php echo $asset->asset_kind === 'poster' ? esc_html__( 'plagát podujatia', KSS_TEXT_DOMAIN ) : esc_html__( 'náhľad podujatia', KSS_TEXT_DOMAIN ); ?></span>
                        <?php endif; ?>
                    </h3>
                    <div class="kss-prod-slot-meta">
                        <?php if ( $asset->deadline ) : ?>
                            <span class="<?php echo $overdue ? 'kss-prod-overdue' : ''; ?>">
                                <?php printf( esc_html__( 'Termín: %s', KSS_TEXT_DOMAIN ), esc_html( date_i18n( 'd.m.Y', strtotime( $asset->deadline ) ) ) ); ?>
                            </span> ·
                        <?php endif; ?>
                        <?php printf( esc_html__( 'Zodpovedný: %s', KSS_TEXT_DOMAIN ), esc_html( $asset->assignee_user_id ? $user_name( $asset->assignee_user_id ) : '–' ) ); ?>
                        &nbsp;
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php esc_attr_e( 'Vymazať podklad aj s verziami a pripomienkami?', KSS_TEXT_DOMAIN ); ?>')">
                            <?php wp_nonce_field( 'kss_prod_delete_asset' ); $redirect_field(); ?>
                            <input type="hidden" name="action"   value="kss_prod_delete_asset">
                            <input type="hidden" name="asset_id" value="<?php echo $asset_id; ?>">
                            <button type="submit" class="button-link kss-delete-link"><?php esc_html_e( 'Vymazať slot', KSS_TEXT_DOMAIN ); ?></button>
                        </form>
                    </div>
                </div>

                <?php if ( $asset->type === 'text' ) : ?>
                    <!-- Text slot -->
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                        <?php wp_nonce_field( 'kss_prod_save_text' ); $redirect_field(); ?>
                        <input type="hidden" name="action"   value="kss_prod_save_text">
                        <input type="hidden" name="asset_id" value="<?php echo $asset_id; ?>">
                        <textarea name="text_content" rows="6" class="large-text"><?php echo esc_textarea( $asset->text_content ?? '' ); ?></textarea>
                        <p>
                            <button type="submit" class="button"><?php esc_html_e( 'Uložiť text', KSS_TEXT_DOMAIN ); ?></button>
                            <?php if ( $asset->text_updated_at ) : ?>
                                <span class="description"><?php printf( esc_html__( 'Naposledy zmenené: %s', KSS_TEXT_DOMAIN ), esc_html( date_i18n( 'd.m.Y H:i', strtotime( $asset->text_updated_at ) ) ) ); ?></span>
                            <?php endif; ?>
                        </p>
                    </form>
                <?php else : ?>
                    <!-- File slot -->
                    <?php if ( $latest ) :
                        $att_id   = (int) $latest->attachment_id;
                        $is_pdf   = get_post_mime_type( $att_id ) === 'application/pdf';
                        $full_url = wp_get_attachment_url( $att_id );
                        $preview  = wp_get_attachment_image_url( $att_id, 'large' );
                        $is_final_version = (int) $asset->final_version_id === (int) $latest->id;
                    ?>
                        <div class="kss-prod-preview">
                            <?php if ( $preview ) : ?>
                                <img src="<?php echo esc_url( $preview ); ?>"
                                     data-full="<?php echo esc_url( $is_pdf ? $preview : $full_url ); ?>"
                                     class="kss-prod-preview-img" alt="">
                            <?php elseif ( $is_pdf ) : ?>
                                <div class="kss-prod-pdf-fallback">
                                    <span class="dashicons dashicons-pdf"></span>
                                    <a href="<?php echo esc_url( $full_url ); ?>" target="_blank"><?php esc_html_e( 'Otvoriť PDF', KSS_TEXT_DOMAIN ); ?></a>
                                    <p class="description"><?php esc_html_e( 'Náhľad PDF nie je na serveri dostupný — na pripomienkovanie je lepší JPG/PNG export.', KSS_TEXT_DOMAIN ); ?></p>
                                </div>
                            <?php else : ?>
                                <p><a href="<?php echo esc_url( $full_url ); ?>" target="_blank"><?php echo esc_html( basename( (string) $full_url ) ); ?></a></p>
                            <?php endif; ?>
                            <p class="kss-prod-version-label">
                                <strong>v<?php echo (int) $latest->version_no; ?></strong>
                                · <?php echo esc_html( date_i18n( 'd.m.Y H:i', strtotime( $latest->created_at ) ) ); ?>
                                · <?php echo esc_html( $user_name( $latest->uploaded_by ) ); ?>
                                <?php if ( $is_pdf ) : ?>
                                    · <a href="<?php echo esc_url( $full_url ); ?>" target="_blank">PDF</a>
                                <?php endif; ?>
                            </p>
                            <p>
                                <?php if ( $asset->status === 'final' ) : ?>
                                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
                                        <?php wp_nonce_field( 'kss_prod_unset_final' ); $redirect_field(); ?>
                                        <input type="hidden" name="action"   value="kss_prod_unset_final">
                                        <input type="hidden" name="asset_id" value="<?php echo $asset_id; ?>">
                                        <button type="submit" class="button"><?php esc_html_e( 'Zrušiť finál', KSS_TEXT_DOMAIN ); ?></button>
                                    </form>
                                <?php else : ?>
                                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
                                        <?php wp_nonce_field( 'kss_prod_set_final' ); $redirect_field(); ?>
                                        <input type="hidden" name="action"     value="kss_prod_set_final">
                                        <input type="hidden" name="asset_id"   value="<?php echo $asset_id; ?>">
                                        <input type="hidden" name="version_id" value="<?php echo (int) $latest->id; ?>">
                                        <button type="submit" class="button button-primary"><?php esc_html_e( 'Označiť ako finál', KSS_TEXT_DOMAIN ); ?></button>
                                    </form>
                                <?php endif; ?>
                            </p>
                        </div>

                        <?php if ( count( $versions ) > 1 ) : ?>
                            <p class="kss-prod-old-versions">
                                <?php esc_html_e( 'Staršie verzie:', KSS_TEXT_DOMAIN ); ?>
                                <?php foreach ( array_slice( $versions, 1 ) as $v ) :
                                    $v_url = wp_get_attachment_url( (int) $v->attachment_id );
                                ?>
                                    <a href="<?php echo esc_url( (string) $v_url ); ?>" target="_blank">
                                        v<?php echo (int) $v->version_no; ?> – <?php echo esc_html( date_i18n( 'd.m.', strtotime( $v->created_at ) ) ); ?>
                                    </a>
                                <?php endforeach; ?>
                            </p>
                        <?php endif; ?>
                    <?php endif; ?>

                    <div class="kss-prod-dropzone" data-asset-id="<?php echo $asset_id; ?>">
                        <p>
                            <?php esc_html_e( 'Pretiahni súbor sem', KSS_TEXT_DOMAIN ); ?>
                            <span class="kss-prod-dropzone-or"><?php esc_html_e( 'alebo', KSS_TEXT_DOMAIN ); ?></span>
                        </p>
                        <p>
                            <button type="button" class="button kss-prod-pick-file"><?php esc_html_e( 'Vybrať súbor', KSS_TEXT_DOMAIN ); ?></button>
                            <button type="button" class="button kss-prod-pick-media"><?php esc_html_e( 'Z knižnice médií', KSS_TEXT_DOMAIN ); ?></button>
                            <input type="file" class="kss-prod-file-input" style="display:none">
                        </p>
                        <p class="kss-prod-upload-status" style="display:none"></p>
                    </div>
                <?php endif; ?>

                <!-- External link -->
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kss-prod-inline-form">
                    <?php wp_nonce_field( 'kss_prod_save_link' ); $redirect_field(); ?>
                    <input type="hidden" name="action"   value="kss_prod_save_link">
                    <input type="hidden" name="asset_id" value="<?php echo $asset_id; ?>">
                    <label><?php esc_html_e( 'Link (Drive a pod.):', KSS_TEXT_DOMAIN ); ?></label>
                    <input type="url" name="external_url" class="regular-text" value="<?php echo esc_attr( $asset->external_url ?? '' ); ?>" placeholder="https://…">
                    <button type="submit" class="button"><?php esc_html_e( 'Uložiť link', KSS_TEXT_DOMAIN ); ?></button>
                    <?php if ( $asset->external_url ) : ?>
                        <a href="<?php echo esc_url( $asset->external_url ); ?>" target="_blank"><?php esc_html_e( 'Otvoriť', KSS_TEXT_DOMAIN ); ?> ↗</a>
                    <?php endif; ?>
                </form>

                <!-- Slot comments -->
                <div class="kss-prod-slot-comments">
                    <?php foreach ( $asset_comments[ $asset_id ] ?? [] as $c ) : ?>
                        <div class="kss-prod-comment">
                            <strong><?php echo esc_html( $user_name( $c->user_id ) ); ?></strong>
                            <span class="kss-prod-comment-time"><?php echo esc_html( date_i18n( 'd.m.Y H:i', strtotime( $c->created_at ) ) ); ?></span>
                            <?php if ( $c->version_no ) : ?>
                                <span class="kss-prod-comment-version"><?php printf( esc_html__( 'k verzii v%d', KSS_TEXT_DOMAIN ), (int) $c->version_no ); ?></span>
                            <?php endif; ?>
                            <p><?php echo nl2br( esc_html( $c->comment ) ); ?></p>
                        </div>
                    <?php endforeach; ?>

                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kss-prod-inline-form">
                        <?php wp_nonce_field( 'kss_prod_add_comment' ); $redirect_field(); ?>
                        <input type="hidden" name="action"   value="kss_prod_add_comment">
                        <input type="hidden" name="event_id" value="<?php echo $event_id; ?>">
                        <input type="hidden" name="asset_id" value="<?php echo $asset_id; ?>">
                        <input type="text" name="comment" class="regular-text" placeholder="<?php esc_attr_e( 'Pripomienka k podkladu…', KSS_TEXT_DOMAIN ); ?>" required>
                        <button type="submit" class="button"><?php esc_html_e( 'Pridať', KSS_TEXT_DOMAIN ); ?></button>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- + Add slot -->
        <details class="kss-prod-add-slot">
            <summary class="button"><?php esc_html_e( '+ Pridať podklad', KSS_TEXT_DOMAIN ); ?></summary>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="kss-prod-inline-form" style="margin-top:10px">
                <?php wp_nonce_field( 'kss_prod_save_asset' ); $redirect_field(); ?>
                <input type="hidden" name="action"   value="kss_prod_save_asset">
                <input type="hidden" name="event_id" value="<?php echo $event_id; ?>">
                <input type="text" name="title" placeholder="<?php esc_attr_e( 'Názov (napr. FB banner 1200×630)', KSS_TEXT_DOMAIN ); ?>" class="regular-text" required>
                <select name="type">
                    <option value="file"><?php esc_html_e( 'Súbor', KSS_TEXT_DOMAIN ); ?></option>
                    <option value="text"><?php esc_html_e( 'Text', KSS_TEXT_DOMAIN ); ?></option>
                </select>
                <select name="asset_kind">
                    <option value="other"><?php esc_html_e( 'Bežný podklad', KSS_TEXT_DOMAIN ); ?></option>
                    <option value="poster"><?php esc_html_e( 'Plagát podujatia', KSS_TEXT_DOMAIN ); ?></option>
                    <option value="cover"><?php esc_html_e( 'Náhľad 1:1 podujatia', KSS_TEXT_DOMAIN ); ?></option>
                </select>
                <?php $assignee_select( 'assignee_user_id' ); ?>
                <input type="date" name="deadline">
                <button type="submit" class="button button-primary"><?php esc_html_e( 'Vytvoriť', KSS_TEXT_DOMAIN ); ?></button>
            </form>
        </details>
    </div>

    <!-- ================= c) Pripomienky ================= -->
    <div class="kss-card kss-prod-card">
        <h2><?php esc_html_e( 'Pripomienky k podujatiu', KSS_TEXT_DOMAIN ); ?></h2>

        <?php if ( empty( $general_comments ) ) : ?>
            <p><em><?php esc_html_e( 'Zatiaľ žiadne všeobecné pripomienky.', KSS_TEXT_DOMAIN ); ?></em></p>
        <?php endif; ?>
        <?php foreach ( $general_comments as $c ) : ?>
            <div class="kss-prod-comment">
                <strong><?php echo esc_html( $user_name( $c->user_id ) ); ?></strong>
                <span class="kss-prod-comment-time"><?php echo esc_html( date_i18n( 'd.m.Y H:i', strtotime( $c->created_at ) ) ); ?></span>
                <p><?php echo nl2br( esc_html( $c->comment ) ); ?></p>
            </div>
        <?php endforeach; ?>

        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
            <?php wp_nonce_field( 'kss_prod_add_comment' ); $redirect_field(); ?>
            <input type="hidden" name="action"   value="kss_prod_add_comment">
            <input type="hidden" name="event_id" value="<?php echo $event_id; ?>">
            <textarea name="comment" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'Nová pripomienka…', KSS_TEXT_DOMAIN ); ?>" required></textarea>
            <p><button type="submit" class="button button-primary"><?php esc_html_e( 'Pridať pripomienku', KSS_TEXT_DOMAIN ); ?></button></p>
        </form>
    </div>
</div>

<!-- Lightbox -->
<div id="kss-prod-lightbox" style="display:none">
    <button type="button" id="kss-prod-lightbox-close" aria-label="<?php esc_attr_e( 'Zavrieť', KSS_TEXT_DOMAIN ); ?>">✕</button>
    <img src="" alt="">
</div>
