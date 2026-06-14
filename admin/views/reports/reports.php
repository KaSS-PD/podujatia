<?php
/**
 * Reports page view — required from KSS_Reports::page_reports().
 * Helper function kss_report_format_select() is defined here (file scope is fine for a view).
 */
defined( 'ABSPATH' ) || exit;

function kss_report_format_select(): void { ?>
    <div style="margin-top:6px">
        <label><?php esc_html_e( 'Formát:', KSS_TEXT_DOMAIN ); ?>
            <select name="output">
                <option value="pdf">PDF</option>
                <option value="csv">CSV</option>
            </select>
        </label>
    </div>
<?php }
?>
<div class="wrap kss-wrap">
    <h1><?php esc_html_e( 'Uzávierky', KSS_TEXT_DOMAIN ); ?></h1>

    <div class="kss-reports-grid">

        <!-- 730 Denný výkaz -->
        <div class="kss-card kss-report-card">
            <h2><?php esc_html_e( '730 – Denný výkaz', KSS_TEXT_DOMAIN ); ?></h2>
            <p class="description"><?php esc_html_e( 'Všetky vstupenky predané v zvolený deň, zoskupené podľa podujatia.', KSS_TEXT_DOMAIN ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'kss_report_730' ); ?>
                <input type="hidden" name="action" value="kss_report_730">
                <label><?php esc_html_e( 'Dátum:', KSS_TEXT_DOMAIN ); ?>
                    <input type="date" name="report_date" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" required>
                </label>
                <?php kss_report_format_select(); ?>
                <div style="margin-top:8px">
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Generovať', KSS_TEXT_DOMAIN ); ?></button>
                </div>
            </form>
        </div>

        <!-- 743 Uzávierka predaja vstupeniek -->
        <div class="kss-card kss-report-card">
            <h2><?php esc_html_e( '743 – Uzávierka predaja', KSS_TEXT_DOMAIN ); ?></h2>
            <p class="description"><?php esc_html_e( 'Súhrn predaja za obdobie, jeden riadok na podujatie.', KSS_TEXT_DOMAIN ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'kss_report_743' ); ?>
                <input type="hidden" name="action" value="kss_report_743">
                <label><?php esc_html_e( 'Od:', KSS_TEXT_DOMAIN ); ?>
                    <input type="date" name="date_from" value="<?php echo esc_attr( date( 'Y-m-01' ) ); ?>" required>
                </label>
                <label style="margin-left:8px"><?php esc_html_e( 'Do:', KSS_TEXT_DOMAIN ); ?>
                    <input type="date" name="date_to" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" required>
                </label>
                <?php kss_report_format_select(); ?>
                <div style="margin-top:8px">
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Generovať', KSS_TEXT_DOMAIN ); ?></button>
                </div>
            </form>
        </div>

        <!-- 746 Vyúčtovanie podujatia -->
        <div class="kss-card kss-report-card">
            <h2><?php esc_html_e( '746 – Vyúčtovanie podujatia', KSS_TEXT_DOMAIN ); ?></h2>
            <p class="description"><?php esc_html_e( 'Detailný prehľad predaja jedného konkrétneho podujatia.', KSS_TEXT_DOMAIN ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'kss_report_746' ); ?>
                <input type="hidden" name="action" value="kss_report_746">
                <label><?php esc_html_e( 'Podujatie:', KSS_TEXT_DOMAIN ); ?>
                    <select name="event_id" required>
                        <option value=""><?php esc_html_e( '– Vybrať –', KSS_TEXT_DOMAIN ); ?></option>
                        <?php foreach ( $events as $ev ) : ?>
                            <option value="<?php echo (int)$ev->id; ?>">
                                <?php echo esc_html( $ev->title . ' (' . $ev->date_start . ')' ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <?php kss_report_format_select(); ?>
                <div style="margin-top:8px">
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Generovať', KSS_TEXT_DOMAIN ); ?></button>
                </div>
            </form>
        </div>

        <!-- 736 Vyúčtovanie dnešného predaja -->
        <div class="kss-card kss-report-card">
            <h2><?php esc_html_e( '736 – Dnešný predaj', KSS_TEXT_DOMAIN ); ?></h2>
            <p class="description"><?php esc_html_e( 'Prehľad všetkých predajov pre dnešný deň (všetky podujatia).', KSS_TEXT_DOMAIN ); ?></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'kss_report_736' ); ?>
                <input type="hidden" name="action" value="kss_report_736">
                <?php kss_report_format_select(); ?>
                <div style="margin-top:8px">
                    <button type="submit" class="button button-primary"><?php esc_html_e( 'Generovať', KSS_TEXT_DOMAIN ); ?></button>
                </div>
            </form>
        </div>

    </div>
</div>
