<?php
if (!defined('ABSPATH')) { exit; }

final class PRTDFT_Workspace
{
    public function __construct()
    {
        add_action('admin_post_prtdft_workspace', [$this, 'document']);
        add_action('admin_post_prtdft_save_workspace', [$this, 'save']);
        add_action('wp_ajax_prtdft_workspace_lookup', [$this, 'lookup']);
        add_action('wp_ajax_prtdft_workspace_dashboard', [$this, 'dashboard']);
        add_action('wp_ajax_prtdft_workspace_ai', [$this, 'assistant']);
    }

    private static function authorize(bool $ajax = false): void
    {
        if (!current_user_can('manage_woocommerce')) wp_die('Permessi insufficienti.', '', ['response' => 403]);
        if ($ajax) check_ajax_referer('prtdft_workspace', 'security');
        if (!PRTDFT_Billing::can_configure(true)) wp_die('Configurazioni e statistiche richiedono il piano completo.', '', ['response' => 403]);
    }

    private static function input(string $name): string
    {
        $value = filter_input(INPUT_POST, $name, FILTER_DEFAULT, FILTER_REQUIRE_SCALAR);
        if (!is_string($value)) $value = filter_input(INPUT_GET, $name, FILTER_DEFAULT, FILTER_REQUIRE_SCALAR);
        return is_string($value) ? sanitize_text_field(wp_unslash($value)) : '';
    }

    public static function render(string $mode = 'config'): void
    {
        if (!current_user_can('manage_woocommerce')) return;
        $url = admin_url('admin-post.php?action=prtdft_workspace&mode=' . ($mode === 'stats' ? 'stats' : 'config'));
        $notice = filter_input(INPUT_GET, 'prtdft_workspace_notice', FILTER_DEFAULT, FILTER_REQUIRE_SCALAR);
        if (is_string($notice)) $url = add_query_arg('notice', sanitize_text_field(wp_unslash($notice)), $url);
        echo '<iframe title="Feed per Trovaprezzi — configurazioni e statistiche" src="' . esc_url($url) . '" style="display:block;width:100%;height:calc(100vh - 52px);min-height:650px;border:0;margin:0;background:#f6f6f7;"></iframe>';
    }

    public function document(): void
    {
        self::authorize();
        nocache_headers();
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Frame-Options: SAMEORIGIN');
        $settings = get_option('prtdft_settings', []);
        $settings = is_array($settings) ? $settings : [];
        $fields = PRTDFT_Settings_Form::values(PRTDFT_Rules::get_rules_from_settings($settings));
        if ($fields['range_price'] === '0') foreach (['min_price','max_price_user'] as $field) {
            if (isset($settings['workspace_fields'][$field])) $fields[$field] = sanitize_text_field((string)$settings['workspace_fields'][$field]);
        }
        $auto_exclude_tpz = $fields['auto_exclude_tpz'];
        $disp0 = $fields['disp0'];
        $qty = $fields['qty'];
        $qty_positive = $fields['qty_positive'];
        $ship_fixed = $fields['ship_fixed'];
        $no_variants = $fields['no_variants'];
        $suffix = $fields['suffix'];
        $gender_cat = $fields['gender_cat'];
        $only_cat = $fields['only_cat'];
        $only_tag = $fields['only_tag'];
        $only_brand = $fields['only_brand'];
        $only_variant = $fields['only_variant'];
        $range_price = $fields['range_price'];
        $min_price = $fields['min_price'];
        $max_price_user = $fields['max_price_user'];
        $qty_not_shopify = $fields['qty_not_shopify'];
        $cat_parz = $fields['cat_parz'];
        $excluded_feed_categories = $fields['excluded_feed_categories'];
        $price_per_unit = $fields['price_per_unit'];
        $escl_cat = $fields['escl_cat'];
        $escl_tag = $fields['escl_tag'];
        $escl_brand = $fields['escl_brand'];
        $escl_prod = $fields['escl_prod'];
        $escl_word = $fields['escl_word'];
        $escl_gen = $fields['escl_gen'];
        $escl_variants_cat = $fields['escl_variants_cat'];
        $other_titles = $fields['other_titles'];
        $other_categories = $fields['other_categories'];
        $code_interno = $fields['code_interno'];
        $minsan = $fields['minsan'];
        $add_perc_price = $fields['add_perc_price'];
        $add_perc_ship = $fields['add_perc_ship'];
        $inc_color_title = $fields['inc_color_title'];
        $inc_size_title = $fields['inc_size_title'];
        $inc_variant_title = $fields['inc_variant_title'];
        $inc_weight_title = $fields['inc_weight_title'];
        $title_in_description = $fields['title_in_description'];
        $type_weight = $fields['type_weight'];
        $div_weight = $fields['div_weight'];
        $group_color = $fields['group_color'];
        $group_size = $fields['group_size'];
        $inc_weight_field_feed = $fields['inc_weight_field_feed'];
        $plan_status = PRTDFT_Billing::status();
        $included_clicks = max(0, (int)($plan_status['plan']['included_clicks'] ?? 300));
        $overage_rate = number_format((float)($plan_status['plan']['overage_per_click'] ?? 0.03), 2, ',', '.');
        $lang = 'it';
        $feed_name = basename((string)wp_parse_url((string)($settings['feed_txt_url'] ?? ''), PHP_URL_PATH));
        require PRTDFT_PLUGIN_DIR . 'views/workspace-stat-labels.php';
        $config = ['ajaxUrl' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('prtdft_workspace'),
            'i18n' => $prtdft_stats_text, 'initialMode' => self::input('mode') === 'stats' ? 'stats' : 'config',
            'fields' => $fields, 'currency' => get_woocommerce_currency()];
        wp_enqueue_style('prtdft-workspace-tags', PRTDFT_PLUGIN_URL . 'assets/vendor/tagify.css', [], '4.39.0');
        wp_enqueue_style('prtdft-workspace', PRTDFT_PLUGIN_URL . 'assets/css/workspace.css', ['prtdft-workspace-tags'], PRTDFT_PLUGIN_VERSION);
        wp_enqueue_script('prtdft-workspace-chart', PRTDFT_PLUGIN_URL . 'assets/vendor/chart.umd.min.js', [], '4.4.1', true);
        wp_enqueue_script('prtdft-workspace-tags', PRTDFT_PLUGIN_URL . 'assets/vendor/tagify.min.js', [], '4.39.0', true);
        wp_enqueue_script('prtdft-workspace-statistics', PRTDFT_PLUGIN_URL . 'assets/js/workspace-statistics.js', ['prtdft-workspace-chart'], PRTDFT_PLUGIN_VERSION, true);
        wp_enqueue_script('prtdft-workspace-navigation', PRTDFT_PLUGIN_URL . 'assets/js/workspace-navigation.js', [], PRTDFT_PLUGIN_VERSION, true);
        wp_enqueue_script('prtdft-workspace-config', PRTDFT_PLUGIN_URL . 'assets/js/workspace-config.js', ['prtdft-workspace-tags', 'prtdft-workspace-statistics', 'prtdft-workspace-navigation'], PRTDFT_PLUGIN_VERSION, true);
        wp_add_inline_script('prtdft-workspace-chart', 'window.PRTDFTWorkspace = ' . wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', 'before');
        ?>
        <!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Feed per Trovaprezzi</title>
        <?php wp_print_styles(['prtdft-workspace-tags', 'prtdft-workspace']); ?>
        </head><body>
        <form method="post" id="tpz-manual-feed-generation-form" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" target="_top" style="display:none">
            <input type="hidden" name="action" value="prtdft_regenerate_feed"><?php wp_nonce_field('prtdft_regenerate_feed'); ?>
        </form>
        <?php require PRTDFT_PLUGIN_DIR . 'views/workspace-header.php'; ?>
        <div id="prtdft-workspace-message" class="prtdft-form-message" role="status"><?php
            if (self::input('notice') === 'saved') echo esc_html('Impostazioni salvate. Aggiornamento del feed avviato.');
            elseif (self::input('notice') !== '') echo esc_html(self::input('notice'));
        ?></div>
        <?php require PRTDFT_PLUGIN_DIR . 'views/workspace-config.php'; ?>
        <?php require PRTDFT_PLUGIN_DIR . 'views/workspace-statistics.php'; ?>
        </div>
        <?php self::render_modal(); ?>
        <?php wp_print_scripts(['prtdft-workspace-config']); ?>
        </body></html>
        <?php
        exit;
    }

    public static function render_ai(): void
    {
        ?>
        <div class="ai-settings-box">
            <div class="ai-settings-box__title">Assistente AI configurazione</div>
            <p class="ai-settings-box__helper">Descrivi il risultato che vuoi ottenere: l’assistente può attivare impostazioni e includere o escludere collezioni, tag, brand, varianti e generi esistenti.</p>
            <div class="ai-settings-box__controls">
                <input type="text" id="ai-settings-question" class="ai-settings-box__input" placeholder="Esempio: voglio escludere i prodotti economici e tenere solo i brand premium">
                <button type="button" id="ai-settings-submit" class="ai-settings-box__button">Chiedi all’AI</button>
            </div><div id="ai-settings-answer" class="ai-settings-box__answer" hidden></div>
        </div>
        <?php
    }

    private static function render_modal(): void
    {
        ?>
        <div id="ai-settings-confirm-modal" class="ai-settings-modal" hidden>
            <div class="ai-settings-modal__backdrop"></div>
            <div class="ai-settings-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="ai-settings-modal-title">
                <div id="ai-settings-modal-title" class="ai-settings-modal__title">Conferma impostazione</div>
                <p class="ai-settings-modal__message">L’AI ha riconosciuto questa impostazione. Vuoi applicarla e salvarla?</p>
                <div id="ai-settings-confirm-question" class="ai-settings-modal__question"></div>
                <div class="ai-settings-modal__actions">
                    <button type="button" id="ai-settings-confirm-no" class="ai-settings-modal__button ai-settings-modal__button--secondary">No</button>
                    <button type="button" id="ai-settings-confirm-yes" class="ai-settings-modal__button ai-settings-modal__button--primary">Sì</button>
                </div>
            </div>
        </div>
        <?php
    }

    public static function render_feed_update(array $settings): void
    {
        $key = 'prtdft_feed_modified_' . md5((string)($settings['shop_id'] ?? ''));
        $modified = get_transient($key);
        if ($modified === false) {
            $modified = '';
            $url = (string)($settings['feed_xml_url'] ?? '');
            if ($url !== '') {
                $response = wp_safe_remote_head($url, ['timeout' => 5]);
                if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
                    $stamp = strtotime((string)wp_remote_retrieve_header($response, 'last-modified'));
                    if ($stamp !== false) $modified = wp_date('d/m/Y H:i', $stamp);
                }
            }
            set_transient($key, $modified, 300);
        }
        echo '<div class="feed-update-info"><div data-feed-last-row><strong>Ultimo aggiornamento:</strong> <span data-feed-last-text>' . esc_html($modified !== '' ? $modified : 'In attesa della generazione') . '</span></div><div data-feed-next-row><strong>Prossimo aggiornamento:</strong> <span data-feed-next-text>Alla prossima sincronizzazione automatica</span></div><button type="submit" form="tpz-manual-feed-generation-form" class="manual-feed-generate-btn" data-feed-manual-button>Genera feed ora</button><small class="manual-feed-generate-help">Le impostazioni salvate sono applicate alla prossima generazione.</small></div>';

    }

    public function save(): void
    {
        self::authorize();
        check_admin_referer('prtdft_save_workspace');
        $settings = get_option('prtdft_settings', []);
        $settings = is_array($settings) ? $settings : [];
        try {
            // Every used field is sanitized by the fixed form schema.
            $input = filter_input_array(INPUT_POST, FILTER_DEFAULT);
            $input = is_array($input) ? $input : [];
            $rules = PRTDFT_Settings_Form::from_post($input, PRTDFT_Rules::get_rules_from_settings($settings));
            $settings['rules_json'] = wp_json_encode($rules, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_array($settings['workspace_fields'] ?? null)) $settings['workspace_fields'] = [];
            foreach (['min_price','max_price_user'] as $field) if (isset($input[$field]) && is_scalar($input[$field])) $settings['workspace_fields'][$field] = sanitize_text_field((string)$input[$field]);
            update_option('prtdft_settings', $settings, false);
            delete_transient('prtdft_dashboard_' . md5((string)($settings['shop_id'] ?? '')));
            PRTDFT_Plugin::dispatch_feed_regeneration_async($settings);
            $notice = 'saved';
        } catch (InvalidArgumentException $e) { $notice = $e->getMessage(); }
        wp_safe_redirect(add_query_arg('prtdft_workspace_notice', $notice, admin_url('admin.php?page=prtdev-product-feed-trovaprezzi')));
        exit;
    }

    public function lookup(): void
    {
        self::authorize(true);
        $type = self::input('type');
        $query = self::input('search');
        $ids = PRTDFT_Settings_Form::list_values(self::input('ids'));
        $result = [];
        if ($type === 'variants') {
            $args = ['post_type' => ['product', 'product_variation'], 'post_status' => 'publish', 'posts_per_page' => 20,
                's' => $query, 'orderby' => 'title', 'order' => 'ASC', 'fields' => 'ids', 'no_found_rows' => true];
            if ($ids) { $args['post__in'] = array_slice(array_filter(array_map('absint', $ids)), 0, 200); $args['posts_per_page'] = 200; unset($args['s']); }
            foreach (get_posts($args) as $id) {
                $product = wc_get_product($id);
                if (!$product || $product->is_type('variable')) continue;
                $result[] = ['value' => (string)$id, 'title' => wp_strip_all_tags($product->get_name())];
            }
        } else {
            $taxonomies = ['collections' => ['product_cat'], 'tags' => ['product_tag'],
                'brands' => ['product_brand', 'pa_brand', 'pa_marca', 'brand'],
                'genders' => ['pa_gender', 'pa_genere', 'gender']];
            foreach ($taxonomies[$type] ?? [] as $taxonomy) {
                if (!taxonomy_exists($taxonomy)) continue;
                $args = ['taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => 20, 'search' => $query];
                if ($ids) { unset($args['search']); $args['number'] = 200; if ($type === 'collections') $args['include'] = array_map('absint', $ids); else $args['name'] = $ids; }
                $terms = get_terms($args);
                if (is_wp_error($terms)) continue;
                foreach ($terms as $term) $result[] = ['value' => $type === 'collections' ? (string)$term->term_id : $term->name, 'title' => $term->name];
            }
            if ($ids && $type !== 'collections') foreach ($ids as $name) $result[] = ['value' => $name, 'title' => $name];
        }
        $unique = [];
        foreach ($result as $item) $unique[$item['value']] = $item;
        wp_send_json(['success' => true, 'items' => array_values($unique)]);
    }

    public function dashboard(): void
    {
        self::authorize(true);
        try {
            wp_send_json(PRTDFT_Workspace_Stats::dashboard(self::input('from'), self::input('to')));
        } catch (Throwable $e) { wp_send_json(['success' => false, 'error' => 'Statistiche momentaneamente non disponibili. Riprova.'], 503); }
    }

    private static function proposal_revision(array $settings): string
    {
        return hash('sha256', wp_json_encode([
            (string)($settings['shop_id'] ?? ''),
            (string)($settings['rules_json'] ?? '[]'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public function assistant(): void
    {
        self::authorize(true);
        $settings = get_option('prtdft_settings', []);
        $current = PRTDFT_Rules::get_rules_from_settings($settings);
        $revision = self::proposal_revision($settings);
        $admin = new PRTDFT_Admin();
        $prefix = 'prtdft_ai_' . get_current_user_id() . '_';
        $stale = ['success' => false, 'error' => 'Le impostazioni sono cambiate o la proposta è scaduta. Chiedi una nuova anteprima.'];
        if (self::input('apply') === '1') {
            $id = self::input('proposal');
            if (!wp_is_uuid($id, 4)) wp_send_json($stale, 409);
            $proposal = get_transient($prefix . $id);
            if (!is_array($proposal) || !hash_equals($revision, $proposal['revision'] ?? '')
                || !is_array($proposal['rules'] ?? null) || !delete_transient($prefix . $id)) {
                wp_send_json($stale, 409);
            }
            $settings['rules_json'] = wp_json_encode($proposal['rules'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($settings['rules_json']) || !update_option('prtdft_settings', $settings, false)) {
                wp_send_json(['success' => false, 'error' => 'Salvataggio non riuscito. Ricarica le impostazioni.'], 409);
            }
            PRTDFT_Plugin::dispatch_feed_regeneration_async($settings);
            wp_send_json(['success' => true, 'applied' => true]);
        }
        $question = self::input('question');
        if ($question === '' || strlen($question) > 2000) wp_send_json(['success' => false, 'error' => 'Descrivi la modifica da applicare.'], 422);
        $result = $admin->build_local_parse_result($question);
        if (empty($result['success']) || (empty($result['rules']) && empty($result['remove_rules']))) {
            // Resolve removal targets against saved rules locally, without sending their values.
            $result = PRTDFT_API::post('parse_rules.php', ['shop_id' => (string)($settings['shop_id'] ?? ''), 'prompt' => $question], true);
        }
        $preview = $admin->preview_ai_rules($result, $current);
        if (!$preview || $preview['rules'] === $current) {
            wp_send_json(['success' => false, 'error' => 'Nessuna modifica applicabile. Verifica le regole attive e riprova.'], 422);
        }
        $id = wp_generate_uuid4();
        if (!set_transient($prefix . $id, ['revision' => $revision, 'rules' => $preview['rules']], 5 * MINUTE_IN_SECONDS)) {
            wp_send_json(['success' => false, 'error' => 'Anteprima non disponibile. Riprova.'], 503);
        }
        wp_send_json(['success' => true, 'proposal' => $id, 'summary' => $preview['summary'], 'applied' => false]);
    }
}
