<?php defined( 'ABSPATH' ) || exit;
$today    = current_time( 'Y-m-d' );
$tomorrow = date( 'Y-m-d', strtotime( '+1 day', strtotime( $today ) ) );
$this_mon = date( 'Y-m', strtotime( $today ) );
?>
<style>
/* ── KaSS POS inline styles — Avada cannot cache these ── */
#kss-pos-app{
    --pos-bg:#21242a;--pos-panel:#2d2f35;--pos-elevated:#363940;--pos-hover:#3d4048;
    --pos-border:rgba(255,255,255,.07);--pos-text:#e0e2e8;--pos-muted:#9fa3ad;
    --pos-accent:#da555c;--pos-accent2:#c44850;--pos-topbar:#1a1c21;
    --pos-green:#4caf50;--pos-blue:#5c9bd6;--pos-radius:6px;
}
/* Layout */
#kss-pos-app{height:calc(100vh - 80px)!important;min-height:560px!important;margin:-20px -9999px 0!important;padding:0 9999px!important;box-sizing:content-box!important;overflow:hidden!important;display:flex!important;flex-direction:column!important;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif!important;font-size:13px!important;color:var(--pos-text)!important;background:var(--pos-bg)!important}
#kss-pos-app .kss-pos-body{position:relative!important;display:block!important;overflow:hidden!important;flex:1!important}
#kss-pos-app .kss-tab-panel{display:flex!important;flex-direction:column!important;overflow:hidden!important;height:100%!important;margin-right:329px!important;background:var(--pos-bg)!important}
#kss-pos-app .kss-tab-panel[hidden]{display:none!important}
#kss-pos-app .kss-pos-right{position:absolute!important;top:0!important;right:0!important;bottom:0!important;width:320px!important;display:flex!important;flex-direction:column!important;overflow:hidden!important;background:var(--pos-panel)!important;border-left:8px solid var(--pos-bg)!important}
#kss-pos-app .kss-event-list-wrap,#kss-pos-app .kss-history-wrap{flex:1!important;overflow-y:auto!important;min-height:0!important}
#kss-pos-app .kss-pos-cart{flex:1!important;overflow-y:auto!important;min-height:0!important}
/* Top bar */
#kss-pos-app .kss-pos-topbar{display:flex!important;align-items:stretch!important;background:var(--pos-topbar)!important;border-bottom:1px solid var(--pos-border)!important;flex-shrink:0!important;min-height:48px!important}
#kss-pos-app .kss-pos-logo{display:flex!important;align-items:center!important;padding:0 20px!important;font-size:15px!important;font-weight:800!important;color:var(--pos-text)!important;letter-spacing:.5px!important;border-right:1px solid var(--pos-border)!important;white-space:nowrap!important}
#kss-pos-app .kss-pos-tabs{display:flex!important;align-items:stretch!important}
#kss-pos-app .kss-pos-tab{display:flex!important;align-items:center!important;gap:6px!important;padding:0 20px!important;font-size:12px!important;font-weight:700!important;letter-spacing:.8px!important;color:var(--pos-muted)!important;cursor:pointer!important;background:none!important;border:none!important;border-bottom:3px solid transparent!important;white-space:nowrap!important}
#kss-pos-app .kss-pos-tab:hover{color:var(--pos-text)!important}
#kss-pos-app .kss-pos-tab.active{color:var(--pos-text)!important;border-bottom-color:var(--pos-accent)!important}
#kss-pos-app .kss-tab-sub{font-size:10px!important;font-weight:400!important;color:var(--pos-muted)!important;display:block!important;line-height:1!important}
#kss-pos-app .kss-pos-cashier{margin-left:auto!important;display:flex!important;align-items:center!important;padding:0 18px!important;font-size:12px!important;color:var(--pos-muted)!important;gap:4px!important}
#kss-pos-app .kss-pos-cashier a{color:var(--pos-muted)!important;text-decoration:none!important}
#kss-pos-app .kss-pos-cashier a:hover{color:var(--pos-accent)!important}
/* Event table */
#kss-pos-app .kss-event-table{width:100%!important;border-collapse:collapse!important}
#kss-pos-app .kss-event-table thead th{position:sticky!important;top:0!important;background:var(--pos-panel)!important;color:var(--pos-muted)!important;font-size:11px!important;font-weight:700!important;letter-spacing:.5px!important;text-transform:uppercase!important;padding:9px 12px!important;text-align:left!important;border-bottom:1px solid var(--pos-border)!important;z-index:1!important}
#kss-pos-app .kss-event-table thead th.num{text-align:right!important}
#kss-pos-app .kss-event-row{cursor:pointer!important;border-bottom:1px solid var(--pos-border)!important}
#kss-pos-app .kss-event-row:hover{background:var(--pos-hover)!important}
#kss-pos-app .kss-event-row td{padding:10px 12px!important;vertical-align:middle!important;color:var(--pos-text)!important}
#kss-pos-app .kss-event-row td.num{text-align:right!important;color:var(--pos-muted)!important}
#kss-pos-app .kss-event-row td.kss-event-name{font-weight:600!important;color:#f0c060!important}
#kss-pos-app .kss-event-row td.kss-event-date{white-space:nowrap!important;color:var(--pos-muted)!important;font-size:12px!important}
#kss-pos-app .kss-event-row td.kss-event-free{color:var(--pos-green)!important;font-weight:600!important}
#kss-pos-app .kss-event-row td.kss-event-res{color:var(--pos-blue)!important}
#kss-pos-app .kss-event-row td.kss-event-sold{color:var(--pos-muted)!important}
#kss-pos-app .kss-event-row td.kss-event-price{color:var(--pos-text)!important;font-weight:600!important;white-space:nowrap!important}
/* Seat map header */
#kss-pos-app .kss-pos-map-header{display:flex!important;align-items:center!important;gap:14px!important;padding:10px 14px!important;background:var(--pos-panel)!important;border-bottom:1px solid var(--pos-border)!important;flex-shrink:0!important}
#kss-pos-app .kss-pos-map-back{display:inline-flex!important;align-items:center!important;color:var(--pos-muted)!important;font-size:12px!important;font-weight:600!important;padding:5px 10px!important;border:1px solid var(--pos-border)!important;border-radius:var(--pos-radius)!important;background:none!important;cursor:pointer!important}
#kss-pos-app .kss-pos-map-back:hover{color:var(--pos-text)!important;border-color:rgba(255,255,255,.25)!important}
#kss-pos-app .kss-pos-map-title{font-size:14px!important;font-weight:700!important;color:var(--pos-text)!important}
#kss-pos-app .kss-pos-map-meta{font-size:12px!important;color:var(--pos-muted)!important;margin-left:auto!important}
#kss-pos-app .kss-pos-map-wrap{flex:1!important;overflow:auto!important;padding:0!important;display:flex!important;flex-direction:column!important;align-items:stretch!important;background:var(--pos-bg)!important}
#kss-pos-app .kss-pos-map-wrap svg{display:block!important;width:100%!important;max-height:540px!important}
#kss-pos-app .kss-pos-map-legend{padding:8px 14px!important}
#kss-pos-app .kss-stage-bar{max-width:none!important;border-radius:0!important}
/* Cart */
#kss-pos-app .kss-pos-cart-header{padding:14px 16px!important;background:var(--pos-topbar)!important;color:var(--pos-text)!important;font-weight:700!important;font-size:13px!important;letter-spacing:.5px!important;display:flex!important;align-items:center!important;gap:8px!important;flex-shrink:0!important}
#kss-pos-app .kss-cart-table{width:100%!important;border-collapse:collapse!important}
#kss-pos-app .kss-cart-table th{color:var(--pos-muted)!important;font-size:10px!important;letter-spacing:.5px!important;text-transform:uppercase!important;padding:6px 10px!important;text-align:left!important;border-bottom:1px solid var(--pos-border)!important}
#kss-pos-app .kss-cart-table td{padding:7px 10px!important;border-bottom:1px solid var(--pos-border)!important;color:var(--pos-text)!important;font-size:12px!important;vertical-align:middle!important}
#kss-pos-app .kss-cart-table td button{background:none!important;border:none!important;color:var(--pos-muted)!important;cursor:pointer!important;font-size:14px!important;padding:0 4px!important}
#kss-pos-app .kss-cart-table td button:hover{color:var(--pos-accent)!important}
#kss-pos-app .kss-cart-total{text-align:right!important;padding:10px!important;font-size:14px!important;color:var(--pos-text)!important;background:var(--pos-elevated)!important}
/* Customer */
#kss-pos-app .kss-pos-customer{padding:8px 12px!important;border-top:1px solid var(--pos-border)!important;flex-shrink:0!important}
#kss-pos-app .kss-pos-customer input{width:100%!important;display:block!important;padding:8px 10px!important;background:var(--pos-elevated)!important;border:1px solid var(--pos-border)!important;border-radius:var(--pos-radius)!important;color:var(--pos-text)!important;font-size:13px!important;margin-bottom:6px!important;outline:none!important;box-shadow:none!important}
#kss-pos-app .kss-pos-customer input::placeholder{color:var(--pos-muted)!important}
/* Discount bar */
#kss-pos-app .kss-pos-discount-bar{padding:8px 12px!important;background:var(--pos-elevated)!important;border-top:1px solid var(--pos-border)!important;display:flex!important;align-items:center!important;gap:8px!important;flex-shrink:0!important}
#kss-pos-app .kss-pos-discount-bar label{color:var(--pos-muted)!important;font-size:12px!important}
#kss-pos-app .kss-pos-discount-bar select{background:var(--pos-panel)!important;border:1px solid var(--pos-border)!important;border-radius:4px!important;color:var(--pos-text)!important;padding:4px 8px!important;font-size:12px!important;flex:1!important}
/* Action buttons */
#kss-pos-app .kss-pos-actions{padding:10px 12px!important;border-top:1px solid var(--pos-border)!important;flex-shrink:0!important}
#kss-pos-app .kss-pos-payment-btns{display:flex!important;gap:6px!important;margin-bottom:8px!important}
#kss-pos-app .kss-btn-payment{flex:1!important;height:40px!important;font-size:13px!important;font-weight:700!important;letter-spacing:.5px!important;border-radius:var(--pos-radius)!important;background:var(--pos-elevated)!important;border:2px solid var(--pos-border)!important;color:var(--pos-muted)!important;cursor:pointer!important}
#kss-pos-app .kss-btn-payment.active,#kss-pos-app .kss-btn-payment:hover{border-color:rgba(255,255,255,.3)!important;color:var(--pos-text)!important}
#kss-pos-app .kss-btn-cash.active{border-color:var(--pos-green)!important;color:var(--pos-green)!important}
#kss-pos-app .kss-btn-card.active{border-color:var(--pos-blue)!important;color:var(--pos-blue)!important}
#kss-pos-app .kss-pos-action-btns{display:grid!important;grid-template-columns:1fr 1fr!important;gap:6px!important}
#kss-pos-app .kss-btn-sell{grid-column:span 2!important;height:48px!important;font-size:15px!important;font-weight:800!important;letter-spacing:1px!important;background:var(--pos-accent)!important;border:none!important;color:#fff!important;border-radius:var(--pos-radius)!important;cursor:pointer!important}
#kss-pos-app .kss-btn-sell:hover:not([disabled]){background:var(--pos-accent2)!important}
#kss-pos-app .kss-btn-sell[disabled]{background:#5a3035!important;color:#8a6065!important;cursor:not-allowed!important}
#kss-pos-app .kss-btn-reserve{height:38px!important;background:var(--pos-elevated)!important;border:1px solid var(--pos-border)!important;color:var(--pos-blue)!important;border-radius:var(--pos-radius)!important;font-weight:700!important;cursor:pointer!important}
#kss-pos-app .kss-btn-reserve:hover:not([disabled]){border-color:var(--pos-blue)!important}
#kss-pos-app .kss-btn-reserve[disabled]{opacity:.4!important;cursor:not-allowed!important}
#kss-pos-app .kss-btn-discount{height:38px!important;background:var(--pos-elevated)!important;border:1px solid var(--pos-border)!important;color:var(--pos-muted)!important;border-radius:var(--pos-radius)!important;cursor:pointer!important}
#kss-pos-app .kss-btn-discount:hover:not([disabled]){color:var(--pos-text)!important}
#kss-pos-app .kss-btn-discount[disabled]{opacity:.4!important;cursor:not-allowed!important}
#kss-pos-app .kss-btn-storno{grid-column:span 2!important;height:36px!important;background:transparent!important;border:1px solid rgba(218,85,92,.4)!important;color:var(--pos-accent)!important;border-radius:var(--pos-radius)!important;font-weight:700!important;cursor:pointer!important;font-size:12px!important}
#kss-pos-app .kss-btn-storno:hover{background:rgba(218,85,92,.1)!important;border-color:var(--pos-accent)!important}
/* Status bar */
#kss-pos-app .kss-pos-statusbar{display:flex!important;padding:6px 12px!important;background:var(--pos-topbar)!important;color:var(--pos-muted)!important;font-size:11px!important;flex-shrink:0!important;border-top:1px solid var(--pos-border)!important;flex-wrap:wrap!important}
#kss-pos-app .kss-pos-statusbar span{padding:0 10px!important;border-right:1px solid var(--pos-border)!important}
#kss-pos-app .kss-pos-statusbar span:first-child{padding-left:0!important}
#kss-pos-app .kss-pos-statusbar span:last-child{border-right:none!important}
#kss-pos-app .kss-pos-statusbar strong{color:var(--pos-text)!important;margin-left:3px!important}
/* History */
#kss-pos-app .kss-history-wrap{padding:14px!important}
#kss-pos-app .kss-history-table{width:100%!important;border-collapse:collapse!important}
#kss-pos-app .kss-history-table th{background:var(--pos-panel)!important;color:var(--pos-muted)!important;font-size:11px!important;letter-spacing:.5px!important;text-transform:uppercase!important;padding:9px 12px!important;text-align:left!important;position:sticky!important;top:0!important}
#kss-pos-app .kss-history-table td{padding:9px 12px!important;border-bottom:1px solid var(--pos-border)!important;color:var(--pos-text)!important;vertical-align:middle!important}
#kss-pos-app .kss-history-table tr:hover td{background:var(--pos-hover)!important}
#kss-pos-app .kss-history-badge{display:inline-block!important;padding:2px 8px!important;border-radius:10px!important;font-size:11px!important;font-weight:600!important}
#kss-pos-app .kss-history-badge.paid{background:rgba(76,175,80,.2)!important;color:#81c784!important}
#kss-pos-app .kss-history-badge.reserved{background:rgba(92,155,214,.2)!important;color:#90caf9!important}
/* Modal — hidden by default, shown via .kss-modal-open class */
#kss-pos-app .kss-modal,body .kss-modal{display:none!important;position:fixed!important;inset:0!important;background:rgba(0,0,0,.7)!important;z-index:99999!important;align-items:center!important;justify-content:center!important}
#kss-pos-app .kss-modal.kss-modal-open,body .kss-modal.kss-modal-open{display:flex!important}
#kss-pos-app .kss-modal-box,body .kss-modal-box{background:#2d2f35!important;border:1px solid rgba(255,255,255,.07)!important;border-radius:10px!important;padding:32px!important;max-width:400px!important;width:90%!important;text-align:center!important;box-shadow:0 16px 48px rgba(0,0,0,.5)!important;color:#e0e2e8!important}
#kss-pos-app .kss-modal-box h3,body .kss-modal-box h3{color:#4caf50!important;margin-top:0!important}
#kss-pos-app .kss-modal-box p,body .kss-modal-box p{color:#9fa3ad!important}
body .kss-modal-box .button{padding:8px 18px!important;border-radius:5px!important;font-size:13px!important;font-weight:600!important;background:#363940!important;border:1px solid rgba(255,255,255,.12)!important;color:#e0e2e8!important;cursor:pointer!important;margin:4px!important;display:inline-block!important;text-decoration:none!important}
body .kss-modal-box .button-primary{background:#da555c!important;border-color:#da555c!important;color:#fff!important}
/* Unnumbered */
#kss-pos-app .kss-unnumbered-table{width:100%!important;border-collapse:collapse!important}
#kss-pos-app .kss-unnumbered-table th{background:var(--pos-panel)!important;color:var(--pos-muted)!important;font-size:11px!important;letter-spacing:.5px!important;text-transform:uppercase!important;padding:8px 12px!important;text-align:left!important;border-bottom:1px solid var(--pos-border)!important}
#kss-pos-app .kss-unnumbered-table td{padding:10px 12px!important;border-bottom:1px solid var(--pos-border)!important;color:var(--pos-text)!important}
#kss-pos-app .kss-unnumbered-table input.kss-qty-input{width:70px!important;background:var(--pos-elevated)!important;border:1px solid var(--pos-border)!important;border-radius:4px!important;color:var(--pos-text)!important;padding:5px 8px!important;text-align:center!important;font-size:14px!important}
#kss-pos-app .kss-unnumbered-table .kss-add-qty{background:var(--pos-elevated)!important;border:1px solid var(--pos-border)!important;color:var(--pos-text)!important;border-radius:4px!important;width:30px!important;height:30px!important;cursor:pointer!important;font-size:16px!important;line-height:1!important;padding:0!important}
</style>
<div class="kss-pos-wrap" id="kss-pos-app">

    <!-- ── Top bar ────────────────────────────────────────── -->
    <div class="kss-pos-topbar">
        <div class="kss-pos-logo">KaSS Pokladňa</div>

        <div class="kss-pos-tabs">
            <button class="kss-pos-tab active" data-tab="program">
                ▤ PROGRAM
                <span class="kss-tab-sub">Výpis podujatí</span>
            </button>
            <button class="kss-pos-tab" data-tab="rezervacie">
                ⊘ REZERVÁCIE
                <span class="kss-tab-sub">História rezerv.</span>
            </button>
            <button class="kss-pos-tab" data-tab="predaj">
                ₿ PREDAJ
                <span class="kss-tab-sub">História predaja</span>
            </button>
        </div>

        <div class="kss-pos-cashier">
            <?php echo esc_html( wp_get_current_user()->display_name ); ?>
            &nbsp;·&nbsp;
            <a href="<?php echo esc_url( wp_logout_url( get_permalink() ) ); ?>"><?php esc_html_e( 'Odhlásiť', KSS_TEXT_DOMAIN ); ?></a>
        </div>
    </div>

    <!-- ── Body ───────────────────────────────────────────── -->
    <div class="kss-pos-body">

        <!-- ── PROGRAM tab ────────────────────────────────── -->
        <div class="kss-tab-panel" id="kss-tab-program">

            <!-- Event list (shown by default) -->
            <div id="kss-event-list-panel" class="kss-event-list-wrap">
                <table class="kss-event-table">
                    <thead>
                        <tr>
                            <th><?php esc_html_e( 'Dátum', KSS_TEXT_DOMAIN ); ?></th>
                            <th><?php esc_html_e( 'Čas', KSS_TEXT_DOMAIN ); ?></th>
                            <th><?php esc_html_e( 'Podujatie', KSS_TEXT_DOMAIN ); ?></th>
                            <th><?php esc_html_e( 'Miesto', KSS_TEXT_DOMAIN ); ?></th>
                            <th class="num"><?php esc_html_e( 'Pred.', KSS_TEXT_DOMAIN ); ?></th>
                            <th class="num"><?php esc_html_e( 'Rezerv.', KSS_TEXT_DOMAIN ); ?></th>
                            <th class="num"><?php esc_html_e( 'Voľné', KSS_TEXT_DOMAIN ); ?></th>
                            <th class="num"><?php esc_html_e( 'Cena', KSS_TEXT_DOMAIN ); ?></th>
                        </tr>
                    </thead>
                    <tbody id="kss-event-tbody">
                    <?php foreach ( $events as $ev ) :
                        $ev_date    = $ev->date_start;
                        $row_class  = 'kss-event-row' . ( $ev_date === $today ? ' kss-today' : '' );
                        $date_label = date_i18n( 'd.m. (D)', strtotime( $ev_date ) );
                    ?>
                        <tr class="<?php echo $row_class; ?>" data-event-id="<?php echo (int)$ev->id; ?>">
                            <td class="kss-event-date"><?php echo esc_html( $date_label ); ?></td>
                            <td class="kss-event-date"><?php echo esc_html( substr( $ev->time_start, 0, 5 ) ); ?></td>
                            <td class="kss-event-name"><?php echo esc_html( $ev->title ); ?></td>
                            <td><?php echo esc_html( $ev->venue_name ?? '' ); ?></td>
                            <td class="num kss-event-sold"><?php echo (int)$ev->sold_count; ?></td>
                            <td class="num kss-event-res"><?php echo (int)$ev->reserved_count; ?></td>
                            <td class="num kss-event-free"><?php echo (int)$ev->free_count; ?></td>
                            <td class="num kss-event-price">
                                <?php echo $ev->min_price ? esc_html( number_format( $ev->min_price, 0, ',', '' ) . ' €' ) : '–'; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ( empty( $events ) ) : ?>
                        <tr><td colspan="8" style="text-align:center;padding:30px;color:var(--pos-muted)">
                            <?php esc_html_e( 'Žiadne aktívne podujatia.', KSS_TEXT_DOMAIN ); ?>
                        </td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Seat map panel (hidden until event is clicked) -->
            <div id="kss-map-panel" style="display:none;flex-direction:column;flex:1;overflow:hidden">
                <div class="kss-pos-map-header">
                    <button type="button" id="kss-map-back" class="kss-pos-map-back">&#8592; Späť</button>
                    <span class="kss-pos-map-title" id="kss-map-title"></span>
                    <span class="kss-pos-map-meta" id="kss-map-meta"></span>
                </div>

                <!-- Numbered seat map -->
                <div class="kss-pos-map-wrap" id="kss-numbered-panel">
                    <div class="kss-stage-bar"><?php esc_html_e( 'JAVISKO / SCÉNA', KSS_TEXT_DOMAIN ); ?></div>
                    <svg id="kss-pos-seat-map" xmlns="http://www.w3.org/2000/svg"
                         width="640" height="520" style="display:block">
                        <g id="kss-pos-elements-layer"></g>
                        <g id="kss-pos-seats-layer"></g>
                    </svg>
                    <div class="kss-pos-map-legend">
                        <span><span class="kss-legend-dot" style="background:#757575;border-radius:2px"></span> Voľné</span>
                        <span><span class="kss-legend-dot" style="background:#ff9800"></span> Vybraté</span>
                        <span><span class="kss-legend-dot" style="background:#fff176;border:2px solid #f9a825"></span> Rezervované</span>
                        <span><span class="kss-legend-dot" style="background:#da555c"></span> Predané</span>
                        <span><span class="kss-legend-dot" style="background:#555"></span> Blokované</span>
                    </div>
                </div>

                <!-- Unnumbered seat selector -->
                <div id="kss-unnumbered-panel" style="display:none" class="kss-pos-map-wrap">
                    <div class="kss-unnumbered-selector">
                        <table class="kss-unnumbered-table" id="kss-unnumbered-table">
                            <thead><tr>
                                <th><?php esc_html_e( 'Cena', KSS_TEXT_DOMAIN ); ?></th>
                                <th><?php esc_html_e( 'Názov', KSS_TEXT_DOMAIN ); ?></th>
                                <th><?php esc_html_e( 'Počet', KSS_TEXT_DOMAIN ); ?></th>
                                <th></th>
                            </tr></thead>
                            <tbody id="kss-unnumbered-tbody"></tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div><!-- #kss-tab-program -->

        <!-- ── REZERVÁCIE tab ─────────────────────────────── -->
        <div class="kss-tab-panel" id="kss-tab-rezervacie" hidden>
            <div class="kss-history-wrap">
                <div id="kss-rezervacie-loading" style="color:var(--pos-muted);padding:20px">
                    <?php esc_html_e( 'Načítavam…', KSS_TEXT_DOMAIN ); ?>
                </div>
                <table class="kss-history-table" id="kss-rezervacie-table" style="display:none">
                    <thead><tr>
                        <th><?php esc_html_e( 'Dátum obj.', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Zákazník', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Podujatie', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Lístky', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Suma', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Stav', KSS_TEXT_DOMAIN ); ?></th>
                    </tr></thead>
                    <tbody id="kss-rezervacie-tbody"></tbody>
                </table>
            </div>
        </div>

        <!-- ── PREDAJ tab ─────────────────────────────────── -->
        <div class="kss-tab-panel" id="kss-tab-predaj" hidden>
            <div class="kss-history-wrap">
                <div id="kss-predaj-loading" style="color:var(--pos-muted);padding:20px">
                    <?php esc_html_e( 'Načítavam…', KSS_TEXT_DOMAIN ); ?>
                </div>
                <table class="kss-history-table" id="kss-predaj-table" style="display:none">
                    <thead><tr>
                        <th><?php esc_html_e( 'Dátum pred.', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Zákazník', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Podujatie', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Lístky', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Suma', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Platba', KSS_TEXT_DOMAIN ); ?></th>
                    </tr></thead>
                    <tbody id="kss-predaj-tbody"></tbody>
                </table>
            </div>
        </div>

        <!-- ── Right: Cart ────────────────────────────────── -->
        <div class="kss-pos-right">
            <div class="kss-pos-cart-header">&#x1F6D2; <?php esc_html_e( 'NÁKUPNÝ KOŠÍK', KSS_TEXT_DOMAIN ); ?></div>

            <div class="kss-pos-cart" id="kss-pos-cart">
                <table id="kss-cart-table" class="kss-cart-table">
                    <thead><tr>
                        <th><?php esc_html_e( 'Miesto', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Cena', KSS_TEXT_DOMAIN ); ?></th>
                        <th><?php esc_html_e( 'Zľava', KSS_TEXT_DOMAIN ); ?></th>
                        <th></th>
                    </tr></thead>
                    <tbody id="kss-cart-items"></tbody>
                    <tfoot><tr>
                        <td colspan="4" class="kss-cart-total">
                            <?php esc_html_e( 'Spolu:', KSS_TEXT_DOMAIN ); ?> <strong id="kss-cart-total-val">0,00 €</strong>
                        </td>
                    </tr></tfoot>
                </table>
            </div>

            <!-- Discount bar -->
            <div class="kss-pos-discount-bar" id="kss-discount-bar" style="display:none">
                <label><?php esc_html_e( 'Zľava:', KSS_TEXT_DOMAIN ); ?>
                    <select id="kss-discount-select">
                        <option value=""><?php esc_html_e( '– bez zľavy –', KSS_TEXT_DOMAIN ); ?></option>
                        <?php foreach ( $discounts as $d ) : ?>
                            <option value="<?php echo (int)$d->id; ?>"
                                    data-type="<?php echo esc_attr( $d->type ); ?>"
                                    data-value="<?php echo esc_attr( $d->value ); ?>">
                                <?php echo esc_html( $d->name ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="button" class="button" id="kss-apply-discount"><?php esc_html_e( 'Použiť', KSS_TEXT_DOMAIN ); ?></button>
            </div>

            <!-- Customer -->
            <div class="kss-pos-customer">
                <input type="text" id="kss-customer-name"  placeholder="<?php esc_attr_e( 'Meno a priezvisko', KSS_TEXT_DOMAIN ); ?>">
                <input type="text" id="kss-customer-phone" placeholder="<?php esc_attr_e( 'Telefón', KSS_TEXT_DOMAIN ); ?>">
            </div>

            <!-- Actions -->
            <div class="kss-pos-actions">
                <div class="kss-pos-payment-btns">
                    <button type="button" class="kss-btn-payment kss-btn-cash active" id="kss-btn-cash">
                        <?php esc_html_e( 'HOTOVÉ', KSS_TEXT_DOMAIN ); ?>
                    </button>
                    <button type="button" class="kss-btn-payment kss-btn-card" id="kss-btn-card">
                        <?php esc_html_e( 'KARTOU', KSS_TEXT_DOMAIN ); ?>
                    </button>
                </div>
                <div class="kss-pos-action-btns">
                    <button type="button" class="kss-btn-sell" id="kss-btn-sell" disabled>
                        <?php esc_html_e( 'PREDAŤ', KSS_TEXT_DOMAIN ); ?>
                    </button>
                    <button type="button" class="kss-btn-discount" id="kss-btn-slevy" disabled>
                        <?php esc_html_e( 'ZĽAVY', KSS_TEXT_DOMAIN ); ?>
                    </button>
                    <button type="button" class="kss-btn-reserve" id="kss-btn-reserve" disabled>
                        <?php esc_html_e( 'REZERVOVAŤ', KSS_TEXT_DOMAIN ); ?>
                    </button>
                    <button type="button" class="kss-btn-storno" id="kss-btn-storno">
                        <?php esc_html_e( 'STORNO', KSS_TEXT_DOMAIN ); ?>
                    </button>
                </div>
            </div>

            <!-- Status bar -->
            <div class="kss-pos-statusbar">
                <span><?php esc_html_e( 'Voľné:', KSS_TEXT_DOMAIN ); ?> <strong id="kss-stat-free">–</strong></span>
                <span><?php esc_html_e( 'Rezerv.:', KSS_TEXT_DOMAIN ); ?> <strong id="kss-stat-reserved">–</strong></span>
                <span><?php esc_html_e( 'Vybraté:', KSS_TEXT_DOMAIN ); ?> <strong id="kss-stat-selected">0</strong></span>
                <span><?php esc_html_e( 'Predané:', KSS_TEXT_DOMAIN ); ?> <strong id="kss-stat-sold">–</strong></span>
            </div>
        </div><!-- .kss-pos-right -->

    </div><!-- .kss-pos-body -->

    <!-- Modal -->
    <div id="kss-print-modal" class="kss-modal">
        <div class="kss-modal-box">
            <h3><?php esc_html_e( 'Vstupenky predané!', KSS_TEXT_DOMAIN ); ?></h3>
            <p id="kss-print-info"></p>
            <a id="kss-print-link" href="#" target="_blank" class="button button-primary"><?php esc_html_e( 'Tlačiť vstupenky (PDF)', KSS_TEXT_DOMAIN ); ?></a>
            <button type="button" class="button" id="kss-print-close"><?php esc_html_e( 'Zavrieť', KSS_TEXT_DOMAIN ); ?></button>
        </div>
    </div>
</div><!-- .kss-pos-wrap -->

<script>
var KSS_POS_Data = {
    event_id:  <?php echo $event ? (int)$event->id : 0; ?>,
    is_unnum:  <?php echo $event && $event->is_unnumbered ? 'true' : 'false'; ?>,
    prices:    <?php echo wp_json_encode( array_values( $prices ) ); ?>,
    discounts: <?php echo wp_json_encode( array_values( array_map( function($d) { return (array)$d; }, $discounts ) ) ); ?>,
    nonce:     '<?php echo wp_create_nonce( 'kss_pos' ); ?>',
    ajax_url:  '<?php echo esc_js( admin_url( 'admin-ajax.php' ) ); ?>',
    event_url: '<?php echo esc_js( get_permalink() . '?event_id=' ); ?>',
    today:     '<?php echo esc_js( $today ); ?>',
    this_mon:  '<?php echo esc_js( $this_mon ); ?>',
    tomorrow:  '<?php echo esc_js( $tomorrow ); ?>'
};
</script>
