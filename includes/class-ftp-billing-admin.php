<?php
if (!defined('ABSPATH')) { exit; }

class PRTDFT_Billing_Admin
{
    public function __construct()
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue']);
        add_action('wp_ajax_prtdft_regenerate_feed_after_activation', [$this, 'ajax_regenerate_after_activation']);
    }

    public function menu(): void
    {
        add_submenu_page(
            'prtdev-product-feed-trovaprezzi',
            'Abbonamento',
            'Abbonamento',
            'manage_woocommerce',
            'prtdev-product-feed-trovaprezzi-billing',
            [$this, 'render']
        );
    }

    public function enqueue(string $hook): void
    {
        if (strpos($hook, 'prtdev-product-feed-trovaprezzi-billing') === false && strpos($hook, 'prtdev-product-feed-trovaprezzi') === false) {
            return;
        }

        $settings = get_option('prtdft_settings', []);
        wp_enqueue_script('stripe-js-v3', 'https://js.stripe.com/v3/', [], '3', true);

        wp_enqueue_script(
            'prtdft-billing-admin',
            PRTDFT_PLUGIN_URL . 'assets/js/billing-admin.js',
            [],
            defined('PRTDFT_PLUGIN_VERSION') ? PRTDFT_PLUGIN_VERSION : '1.6.1',
            true
        );

        wp_localize_script('prtdft-billing-admin', 'PRTDFTBilling', [
            'baseApi' => trailingslashit($settings['api_base_url'] ?? PRTDFT_Plugin::CORRECT_API_BASE_URL),
            'shopId' => (string)($settings['shop_id'] ?? ''),
            'apiToken' => (string)($settings['api_token'] ?? ''),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'regenNonce' => wp_create_nonce('prtdft_regenerate_feed_after_activation'),
            'messages' => [
                'modalTitle' => 'Completa l\'abbonamento Stripe',
                'loading' => 'Caricamento checkout Stripe...',
                'close' => 'Chiudi',
                'portalWarning' => 'La gestione/disdetta abbonamento usa il Customer Portal Stripe, che Stripe ospita su una pagina dedicata.',
            ],
        ]);
    }

    public function ajax_regenerate_after_activation(): void
    {
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => 'Permessi insufficienti'], 403);
        }
        check_ajax_referer('prtdft_regenerate_feed_after_activation', 'nonce');
        if (!PRTDFT_Billing::is_subscription_active(true)) {
            wp_send_json_error(['message' => 'Abbonamento non attivo'], 422);
        }
        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) $settings = [];
        PRTDFT_Billing::clear_cache();
        PRTDFT_Plugin::dispatch_feed_regeneration_async($settings);
        wp_send_json_success(['message' => 'Rigenerazione feed avviata']);
    }


    public function render(): void
    {
        if (!current_user_can('manage_woocommerce')) return;

        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) $settings = [];
        $connected = ($settings['connected'] ?? 'no') === 'yes';
        $status = $connected ? PRTDFT_Billing::status(true) : ['success' => false, 'subscription' => ['status' => 'inactive', 'can_generate_feed' => false], 'fiscal_profile_completed' => false];
        $profile = $connected ? PRTDFT_Billing::profile(true) : ['success' => false, 'profile' => null, 'is_completed' => false];

        $subscription = isset($status['subscription']) && is_array($status['subscription']) ? $status['subscription'] : ['status' => 'inactive', 'can_generate_feed' => false];
        $estimate = isset($status['estimate']) && is_array($status['estimate']) ? $status['estimate'] : [
            'period_start' => '',
            'period_end' => '',
            'total_clicks' => 0,
            'billable_clicks' => 0,
            'total_amount' => 15,
        ];
        $fiscalCompleted = !empty($status['fiscal_profile_completed']);
        $subscriptionStatus = (string)($subscription['status'] ?? 'inactive');
        $activeLike = in_array($subscriptionStatus, ['trialing', 'active'], true);
        ?>
        <div class="wrap">
            <h1>Abbonamento Feed per Trovaprezzi</h1>

            <?php $ftpNotice = filter_input(INPUT_GET, 'prtdft_notice', FILTER_DEFAULT, FILTER_REQUIRE_SCALAR); ?>
            <?php if (is_string($ftpNotice) && $ftpNotice !== '') : ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php echo esc_html(sanitize_text_field(wp_unslash($ftpNotice)) === 'registered' ? 'Negozio collegato correttamente. Prosegui con il passaggio successivo.' : 'Operazione completata.'); ?></p>
                </div>
            <?php endif; ?>
            <?php $ftpError = filter_input(INPUT_GET, 'prtdft_error', FILTER_DEFAULT, FILTER_REQUIRE_SCALAR); ?>
            <?php if (is_string($ftpError) && $ftpError !== '') : ?>
                <div class="notice notice-error is-dismissible">
                    <p style="word-break:break-word;"><?php echo esc_html(sanitize_text_field(wp_unslash($ftpError))); ?></p>
                </div>
            <?php endif; ?>

            <div style="max-width:920px;">
                <div style="background:#fff;padding:20px;border:1px solid #ddd;">
                    <h2 style="margin-top:0;">Procedura guidata</h2>
                    <p>Per completare l'attivazione del plugin, segui questi passaggi uno alla volta.</p>
                    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
                        <span style="padding:8px 12px;border-radius:999px;background:<?php echo $connected ? '#d1fae5' : '#e5e7eb'; ?>;color:#111827;font-weight:600;">1. Negozio collegato</span>
                        <span style="padding:8px 12px;border-radius:999px;background:<?php echo $fiscalCompleted ? '#d1fae5' : '#e5e7eb'; ?>;color:#111827;font-weight:600;">2. Dati fatturazione</span>
                        <span style="padding:8px 12px;border-radius:999px;background:<?php echo $activeLike ? '#d1fae5' : '#e5e7eb'; ?>;color:#111827;font-weight:600;">3. Abbonamento</span>
                    </div>
                </div>

                <?php if (!$connected) : ?>
                    <div style="background:#fff;padding:20px;border:1px solid #ddd;margin-top:20px;">
                        <h2 style="margin-top:0;">Passaggio 1 di 3: collega il negozio</h2>
                        <p>Prima devi collegare il negozio a prtdev.com. Questo genera automaticamente i dati tecnici necessari e prepara i passaggi successivi.</p>
                        <p style="margin-top:18px;">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi')); ?>" class="button button-primary button-large">Vai al collegamento negozio</a>
                        </p>
                    </div>

                <?php elseif (!$fiscalCompleted) : ?>
                    <div id="prtdft-billing-app" style="max-width:920px;">
                        <div style="background:#fff;padding:20px;border:1px solid #ddd;margin-top:20px;">
                            <h2 style="margin-top:0;">Passaggio 2 di 3: inserisci i dati per la fatturazione</h2>
                            <p>Compila l'anagrafica fiscale obbligatoria. Dopo il salvataggio, passerai automaticamente alla schermata di sottoscrizione.</p>
                            <form id="prtdft-fiscal-form">
                                <table class="form-table">
                                    <tr><th>Ragione sociale</th><td><input type="text" name="company_name" class="regular-text" value="<?php echo esc_attr((string)($profile['profile']['company_name'] ?? '')); ?>"></td></tr>
                                    <tr><th>Partita IVA</th><td><input type="text" name="vat_number" class="regular-text" placeholder="1234567890" value="<?php echo esc_attr((string)($profile['profile']['vat_number'] ?? '')); ?>"></td></tr>
                                    <tr><th>Codice fiscale</th><td><input type="text" name="tax_code" class="regular-text" value="<?php echo esc_attr((string)($profile['profile']['tax_code'] ?? '')); ?>"></td></tr>
                                    <tr><th>Indirizzo</th><td><input type="text" name="address_line1" class="regular-text" value="<?php echo esc_attr((string)($profile['profile']['address_line1'] ?? '')); ?>"></td></tr>
                                    <tr><th>CAP</th><td><input type="text" name="postcode" class="regular-text" value="<?php echo esc_attr((string)($profile['profile']['postcode'] ?? '')); ?>"></td></tr>
                                    <tr><th>Citta</th><td><input type="text" name="city" class="regular-text" value="<?php echo esc_attr((string)($profile['profile']['city'] ?? '')); ?>"></td></tr>
                                    <tr><th>Provincia</th><td><input type="text" name="province" class="regular-text" maxlength="2" value="<?php echo esc_attr((string)($profile['profile']['province'] ?? '')); ?>"></td></tr>
                                    <tr><th>Nazione</th><td><input type="text" name="country_code" class="regular-text" value="<?php echo esc_attr((string)($profile['profile']['country_code'] ?? 'IT')); ?>"></td></tr>
                                    <tr><th>Email amministrativa</th><td><input type="email" name="admin_email" class="regular-text" value="<?php echo esc_attr((string)($profile['profile']['admin_email'] ?? '')); ?>"></td></tr>
                                    <tr><th>PEC</th><td><input type="email" name="pec" class="regular-text" value="<?php echo esc_attr((string)($profile['profile']['pec'] ?? '')); ?>"></td></tr>
                                    <tr><th>Codice destinatario</th><td><input type="text" name="sdi_code" class="regular-text" value="<?php echo esc_attr((string)($profile['profile']['sdi_code'] ?? '')); ?>"></td></tr>
                                </table>
                                <p><button type="submit" class="button button-primary button-large">Salva anagrafica fiscale e continua</button></p>
                            </form>
                            <div id="prtdft-fiscal-status"></div>
                        </div>
                    </div>

                <?php elseif (!$activeLike) : ?>
                    <div id="prtdft-billing-app" style="max-width:920px;">
                        <div style="background:#fff;padding:20px;border:1px solid #ddd;margin-top:20px;">
                            <h2 style="margin-top:0;">Passaggio 3 di 3: sottoscrivi l'abbonamento</h2>

                            <div style="background:#f8fafc;border:1px solid #dbeafe;border-radius:10px;padding:18px 20px;margin-bottom:20px;">
                                <h3 style="margin-top:0;">Riepilogo dell'abbonamento che stai per attivare</h3>
                                <p><strong>Prova gratuita:</strong> 14 giorni</p>
                                <p><strong>Canone dopo la prova:</strong> 15,00 € al mese</p>
                                <p><strong>Incluso nel canone:</strong> 500 click per ogni ciclo mensile</p>
                                <p><strong>Click oltre soglia:</strong> 0,03 € per ogni click oltre i 500</p>
                                <p><strong>Rinnovo:</strong> automatico ogni mese fino a disdetta</p>
                                <p><strong>Disdetta:</strong> sempre disponibile dalla sezione abbonamento</p>
                                <p><strong>Fatturazione:</strong> automatica in base ai dati fiscali inseriti</p>
                                <p><strong>Feed:</strong> verra sbloccato subito al completamento della prova gratuita / attivazione abbonamento</p>
                            </div>

                            <p style="margin-top:20px;">
                                <button class="button button-primary button-large" id="prtdft-start-checkout">Attiva prova gratuita di 14 giorni</button>
                            </p>
                        </div>
                    </div>

                <?php else : ?>
                    <div id="prtdft-billing-app" style="max-width:920px;">
                        <div style="background:#fff;padding:20px;border:1px solid #ddd;margin-top:20px;">
                            <h2 style="margin-top:0;">Abbonamento attivo</h2>
                            <p><strong>Stato:</strong> <?php echo $subscriptionStatus === 'trialing' ? 'trialing (prova gratuita attiva)' : 'active'; ?></p>
                            <p><strong>Periodo corrente:</strong> <?php echo esc_html((string)($estimate['period_start'] ?? '-')); ?> -> <?php echo esc_html((string)($estimate['period_end'] ?? '-')); ?></p>
                            <p><strong>Click ciclo:</strong> <?php echo esc_html((string)($estimate['total_clicks'] ?? '0')); ?></p>
                            <p><strong>Click eccedenti:</strong> <?php echo esc_html((string)($estimate['billable_clicks'] ?? '0')); ?></p>
                            <p><strong>Importo stimato:</strong> € <?php echo esc_html(number_format((float)($estimate['total_amount'] ?? 0), 2, ',', '.')); ?></p>
                            <p><strong>Feed abilitato:</strong> <?php echo !empty($subscription['can_generate_feed']) ? 'Si' : 'No'; ?></p>
                            <p style="margin-top:18px;">
                                <button class="button button-primary button-large" id="prtdft-open-portal">Gestisci / Disdici abbonamento</button>
                            </p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <div id="prtdft-stripe-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:99999;align-items:center;justify-content:center;padding:24px;">
                <div style="background:#fff;width:min(980px,96vw);height:min(860px,92vh);border-radius:12px;box-shadow:0 20px 60px rgba(0,0,0,.3);display:flex;flex-direction:column;overflow:hidden;">
                    <div style="display:flex;align-items:center;justify-content:space-between;padding:16px 20px;border-bottom:1px solid #ddd;">
                        <strong id="prtdft-stripe-modal-title">Completa l'abbonamento Stripe</strong>
                        <button type="button" class="button" id="prtdft-stripe-modal-close">Chiudi</button>
                    </div>
                    <div id="prtdft-stripe-modal-message" style="padding:16px 20px;border-bottom:1px solid #eee;">Caricamento checkout Stripe...</div>
                    <div id="prtdft-stripe-checkout-container" style="flex:1;min-height:480px;overflow:auto;padding:0 16px 16px 16px;"></div>
                </div>
            </div>
        </div>
        <?php
    }

}
