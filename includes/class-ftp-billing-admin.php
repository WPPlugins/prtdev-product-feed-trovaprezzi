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
        add_submenu_page('prtdev-product-feed-trovaprezzi', 'Statistiche', 'Statistiche', 'manage_woocommerce', 'prtdev-product-feed-trovaprezzi-statistics', [$this, 'render_statistics']);
    }

    public static function resolve_step(int $requested, bool $connected, bool $fiscalCompleted): int
    {
        $available = !$connected ? 1 : ($fiscalCompleted ? 3 : 2);
        return $requested >= 1 && $requested <= 3 ? min($requested, $available) : $available;
    }

    public static function render_steps(bool $connected, bool $fiscalCompleted, bool $active, int $current): void
    {
        $available = !$connected ? 1 : ($fiscalCompleted ? 3 : 2);
        $completed = [1 => $connected, 2 => $fiscalCompleted, 3 => $active];
        ?>
        <nav aria-label="Passaggi della procedura guidata" style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
            <?php foreach ([1 => 'Negozio collegato', 2 => 'Dati fatturazione', 3 => 'Abbonamento'] as $step => $label) : ?>
                <?php $style = 'display:inline-block;padding:8px 12px;border-radius:999px;background:' . ($completed[$step] ? '#d1fae5' : '#e5e7eb') . ';color:#111827;font-weight:600;text-decoration:none;'; ?>
                <?php if ($step <= $available) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi-billing&prtdft_step=' . $step)); ?>" style="<?php echo esc_attr($style); ?>"<?php if ($step === $current) : ?> aria-current="step"<?php endif; ?>><?php echo esc_html($step . '. ' . $label); ?></a>
                <?php else : ?>
                    <span aria-disabled="true" style="<?php echo esc_attr($style); ?>"><?php echo esc_html($step . '. ' . $label); ?></span>
                <?php endif; ?>
            <?php endforeach; ?>
        </nav>
        <?php
    }

    public static function render_plans(array $status, bool $active = false): void
    {
        $current = (string)($status['plan']['code'] ?? '');
        $selected = $active && in_array($current, ['feed', 'complete'], true) ? $current : 'complete';
        ?>
        <fieldset id="prtdft-plan-picker" style="margin:16px 0;max-width:920px;">
            <legend><h2>Scegli il piano</h2></legend>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(250px,1fr));gap:16px;">
                <label style="display:block;border:1px solid #ccd0d4;padding:20px;background:#fff;">
                    <input type="radio" name="prtdft_plan" value="complete" <?php checked($selected, 'complete'); ?>>
                    Feed, configurazioni e statistiche
                    <span style="display:block;margin:8px 0 0 24px;font-size:12px;color:#50575e;">Il più usato</span>
                    <p style="font-size:24px;">9 € al mese + CPC</p>
                    <p>Trasmissione e aggiornamenti del feed, modifica delle configurazioni, assistente e statistiche dei click. 300 click inclusi per ciclo mensile, poi 0,03 € per ogni click eccedente.</p>
                </label>
                <label style="display:block;border:1px solid #ccd0d4;padding:20px;background:#fff;">
                    <input type="radio" name="prtdft_plan" value="feed" <?php checked($selected, 'feed'); ?>>
                    Trasmissione e aggiornamenti feed
                    <p style="font-size:24px;">9 € al mese</p>
                    <p>Nessun costo per click. Il feed continua ad aggiornarsi usando le configurazioni salvate. Modifica delle configurazioni, assistente e statistiche non inclusi.</p>
                </label>
            </div>
            <p>IVA non applicata. Rinnovo automatico mensile fino a disdetta, disponibile dalla sezione Abbonamento. Gli eventuali costi di Trovaprezzi sono separati.</p>
            <?php if (!$active) : ?><p>Prova gratuita di 14 giorni per i negozi idonei alla prima attivazione. Nessun addebito durante la prova.</p><?php endif; ?>
            <?php if ($active && $current === 'legacy') : ?><p>Il tuo abbonamento precedente conserva le condizioni accettate. Puoi passare volontariamente a uno dei nuovi piani da 9 €.</p><?php endif; ?>
            <?php if ($active) : ?><p>Il cambio non avvia una nuova prova e non genera addebiti immediati. I click già maturati con il piano completo restano conteggiati nel ciclo corrente.</p><?php endif; ?>
            <label><input type="checkbox" id="prtdft-plan-consent" value="1"> <span id="prtdft-plan-consent-text" aria-live="polite"><?php echo esc_html($selected === 'complete' ? 'Confermo il costo di 9 € al mese e accetto il costo di 0,03 € per click oltre i 300 inclusi per ciclo mensile.' : 'Confermo il costo di 9 € al mese.'); ?></span></label>
            <?php if ($active) : ?><p><button type="button" class="button button-primary" id="prtdft-change-plan">Applica il piano selezionato</button></p><div id="prtdft-plan-status" role="status"></div><?php endif; ?>
        </fieldset>
        <?php
    }

    public function render_statistics(): void
    {
        if (!current_user_can('manage_woocommerce')) return;
        echo '<div class="wrap"><h1>Statistiche Trovaprezzi</h1>';
        if (!PRTDFT_Billing::can_configure(true)) {
            echo '<p>Le statistiche richiedono il piano con configurazioni e statistiche.</p><p><a href="' . esc_url(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi-billing')) . '">Scegli il piano</a></p></div>';
            return;
        }
        $result = PRTDFT_API::post('statistics.php', [], true);
        if (empty($result['success'])) { echo '<p>Statistiche momentaneamente non disponibili.</p></div>'; return; }
        $stats = $result['statistics'] ?? [];
        echo '<p>Click registrati negli ultimi 30 giorni. I conteggi statistici comprendono anche la prova gratuita. I click fatturabili sono indicati separatamente nella sezione Abbonamento.</p>';
        foreach (['daily' => 'Click per giorno', 'products' => 'Prodotti più visitati'] as $key => $title) {
            echo '<h2>' . esc_html($title) . '</h2><table class="widefat striped"><thead><tr><th>' . ($key === 'daily' ? 'Giorno' : 'Prodotto') . '</th><th>Click</th></tr></thead><tbody>';
            $rows = isset($stats[$key]) && is_array($stats[$key]) ? $stats[$key] : [];
            foreach ($rows as $row) {
                $label = $key === 'daily' ? (string)($row['day'] ?? '') : ((string)($row['title'] ?? '') ?: 'Prodotto ' . (int)($row['product_id'] ?? 0));
                echo '<tr><td>' . esc_html($label) . '</td><td>' . esc_html((string)(int)($row['clicks'] ?? 0)) . '</td></tr>';
            }
            if (!$rows) echo '<tr><td colspan="2">Nessun click nel periodo.</td></tr>';
            echo '</tbody></table>';
        }
        echo '</div>';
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
        $requestedStep = filter_input(INPUT_GET, 'prtdft_step', FILTER_VALIDATE_INT);
        $step = self::resolve_step((int)$requestedStep, $connected, $fiscalCompleted);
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
                    <?php self::render_steps($connected, $fiscalCompleted, $activeLike, $step); ?>
                </div>

                <?php if ($step === 1) : ?>
                    <div style="background:#fff;padding:20px;border:1px solid #ddd;margin-top:20px;">
                        <h2 style="margin-top:0;">Passaggio 1 di 3: collegamento del negozio</h2>
                        <p><?php echo esc_html($connected ? 'Il negozio è collegato. Puoi aggiornare i dati del collegamento.' : 'Collega il negozio per proseguire con i dati di fatturazione.'); ?></p>
                        <p><?php echo esc_html(get_bloginfo('name')); ?><br><a href="<?php echo esc_url(home_url('/')); ?>"><?php echo esc_html(home_url('/')); ?></a></p>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="prtdft_register_shop">
                            <?php wp_nonce_field('prtdft_register_shop'); ?>
                            <p><label for="prtdft-utm-source">Sorgente del traffico (utm_source)</label><br><input id="prtdft-utm-source" type="text" name="utm_source" class="regular-text" value="<?php echo esc_attr((string)($settings['utm_source'] ?? 'Trovaprezzi')); ?>"></p>
                            <p><button type="submit" class="button button-primary button-large"><?php echo esc_html($connected ? 'Aggiorna collegamento' : 'Collega negozio'); ?></button></p>
                        </form>
                        <?php if ($connected) : ?><p><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi-billing&prtdft_step=2')); ?>">Continua con i dati di fatturazione</a></p><?php endif; ?>
                    </div>

                <?php elseif ($step === 2) : ?>
                    <div id="prtdft-billing-app" style="max-width:920px;">
                        <div style="background:#fff;padding:20px;border:1px solid #ddd;margin-top:20px;">
                            <h2 style="margin-top:0;">Passaggio 2 di 3: inserisci i dati per la fatturazione</h2>
                            <p>Inserisci o modifica i dati di fatturazione. Dopo il salvataggio, tornerai alla sezione Abbonamento.</p>
                            <form id="prtdft-fiscal-form">
                                <table class="form-table">
                                    <tr><th>Ragione sociale</th><td><input type="text" name="company_name" class="regular-text" value="<?php echo esc_attr((string)($profile['profile']['company_name'] ?? '')); ?>"></td></tr>
                                    <tr><th>Partita IVA</th><td><input type="text" name="vat_number" class="regular-text" placeholder="11 cifre, IT facoltativo" value="<?php echo esc_attr((string)($profile['profile']['vat_number'] ?? '')); ?>"></td></tr>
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

                            <?php self::render_plans($status); ?>

                            <p style="margin-top:20px;">
                                <button class="button button-primary button-large" id="prtdft-start-checkout">Attiva prova gratuita di 14 giorni</button>
                            </p>
                        </div>
                    </div>

                <?php else : ?>
                    <div id="prtdft-billing-app" style="max-width:920px;">
                        <div style="background:#fff;padding:20px;border:1px solid #ddd;margin-top:20px;">
                            <h2 style="margin-top:0;">Abbonamento attivo</h2>
                            <?php self::render_plans($status, true); ?>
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
