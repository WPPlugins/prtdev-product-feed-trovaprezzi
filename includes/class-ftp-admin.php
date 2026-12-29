<?php
if (!defined('ABSPATH')) { exit; }

class PRTDFT_Admin
{
    public function __construct()
    {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_post_prtdft_register_shop', [$this, 'register_shop']);
        add_action('admin_post_prtdft_regenerate_feed', [$this, 'regenerate_feed']);
        add_action('admin_post_prtdft_ai_parse_rules', [$this, 'ai_parse_rules']);
        add_action('admin_post_prtdft_apply_ai_rules', [$this, 'apply_ai_rules']);
        add_action('admin_post_prtdft_update_rules', [$this, 'update_rules']);
        add_action('wp_ajax_prtdft_local_parse_rules', [$this, 'ajax_local_parse_rules']);
        add_action('wp_ajax_prtdft_product_suggestions', [$this, 'ajax_product_suggestions']);
    }

    public function enqueue_assets(string $hook): void
    {
        if (strpos($hook, 'prtdev-product-feed-trovaprezzi') === false) {
            return;
        }

        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) {
            $settings = [];
        }

        wp_register_style('prtdft-admin-page', false, [], PRTDFT_PLUGIN_VERSION);
        wp_enqueue_style('prtdft-admin-page');
        wp_add_inline_style('prtdft-admin-page', $this->get_admin_inline_style());

        wp_register_script('prtdft-admin-page', false, [], PRTDFT_PLUGIN_VERSION, true);
        wp_enqueue_script('prtdft-admin-page');
        wp_add_inline_script('prtdft-admin-page', $this->get_admin_inline_script($settings));
    }

    private function get_admin_inline_style(): string
    {
        return trim(<<<'CSS'
.prtdft-admin-grid{display:grid;grid-template-columns:minmax(0,2fr) minmax(320px,1fr);gap:20px;align-items:start}
.prtdft-admin-card{background:#fff;padding:20px;border:1px solid #ddd;min-width:0}
.prtdft-admin-pre{background:#f6f7f7;padding:12px;overflow:auto;white-space:pre-wrap;word-break:break-word;overflow-wrap:anywhere}
.prtdft-admin-code{white-space:pre-wrap;word-break:break-word;overflow-wrap:anywhere}
.prtdft-admin-inline-code{white-space:normal;word-break:break-word;overflow-wrap:anywhere}
.prtdft-admin-links a,.prtdft-admin-links code{word-break:break-word;overflow-wrap:anywhere}
.prtdft-example-wrap{display:flex;flex-wrap:wrap;gap:8px}
.prtdft-example-wrap .button{max-width:100%;white-space:normal;height:auto;line-height:1.4;padding-top:6px;padding-bottom:6px;text-align:left}
.prtdft-prompt-autocomplete{position:relative;margin-top:6px}
.prtdft-prompt-suggestions{display:none;position:absolute;left:0;right:0;top:0;z-index:1000;background:#fff;border:1px solid #ccd0d4;box-shadow:0 4px 12px rgba(0,0,0,.08);max-height:240px;overflow:auto}
.prtdft-prompt-suggestion{padding:10px 12px;cursor:pointer;border-bottom:1px solid #f0f0f1}
.prtdft-prompt-suggestion:last-child{border-bottom:none}
.prtdft-prompt-suggestion.is-active,.prtdft-prompt-suggestion:hover{background:#f0f6fc}
.prtdft-prompt-help{display:none;margin-top:6px;color:#50575e;font-size:12px}
.prtdft-filter-list{display:flex;flex-wrap:wrap;gap:10px;margin-top:12px}
.prtdft-filter-chip{display:inline-flex;align-items:center;gap:8px;padding:10px 12px;border:1px solid #d0d7de;border-radius:999px;background:#f6f8fa;max-width:100%}
.prtdft-filter-chip-text{line-height:1.35}
.prtdft-filter-remove{display:inline-flex;align-items:center;justify-content:center;width:24px;height:24px;border:none;border-radius:999px;background:#fff;color:#b42318;cursor:pointer;font-size:16px;font-weight:700;padding:0}
.prtdft-filter-remove:hover{background:#fee4e2}
.prtdft-ai-modal-backdrop{display:none;position:fixed;inset:0;background:rgba(17,24,39,.55);z-index:100000;align-items:center;justify-content:center;padding:24px}
.prtdft-ai-modal{background:#fff;width:min(720px,100%);max-height:min(85vh,900px);overflow:auto;border-radius:16px;box-shadow:0 24px 80px rgba(0,0,0,.22);padding:24px}
.prtdft-ai-modal-actions{display:flex;gap:10px;justify-content:flex-end;margin-top:20px;flex-wrap:wrap}
.prtdft-ai-modal-list{margin:12px 0 0 18px}
.prtdft-ai-choice-group{display:grid;gap:10px;margin-top:16px}
.prtdft-ai-choice{border:1px solid #d0d7de;border-radius:12px;padding:12px 14px;background:#fff}
.prtdft-ai-choice label{display:flex;gap:10px;align-items:flex-start;cursor:pointer}
.prtdft-ai-choice-title{font-weight:600;display:block}
.prtdft-ai-choice-desc{display:block;color:#50575e;margin-top:2px}
.prtdft-ai-choice-select{margin-top:10px;width:100%;max-width:100%}
@media (max-width: 1200px){
    .prtdft-admin-grid{grid-template-columns:minmax(0,1fr)}
}
CSS);
    }

    private function get_admin_inline_script(array $settings): string
    {
        ob_start();
        ?>
document.addEventListener('DOMContentLoaded', function () {
    var textarea = document.getElementById('prtdft-config-prompt');
    var hiddenRules = document.getElementById('prtdft-rules-json-hidden');
    var hiddenSummary = document.getElementById('prtdft-ai-summary-hidden');
    var hiddenWarnings = document.getElementById('prtdft-ai-warnings-hidden');
    var hiddenLast = document.getElementById('prtdft-ai-last-result-hidden');
    var aiButton = document.getElementById('prtdft-ai-button');
    var aiStatus = document.getElementById('prtdft-ai-status');
    var applyAiForm = document.getElementById('prtdft-apply-ai-form');
    var applyPrompt = document.getElementById('prtdft-apply-prompt');
    var applyResult = document.getElementById('prtdft-apply-result');
    var updateRulesForm = document.getElementById('prtdft-update-rules-form');
    var updatePrompt = document.getElementById('prtdft-update-prompt');
    var updateRulesJson = document.getElementById('prtdft-update-rules-json');
    var updateAiSummary = document.getElementById('prtdft-update-ai-summary');
    var updateAiWarnings = document.getElementById('prtdft-update-ai-warnings');
    var updateAiLast = document.getElementById('prtdft-update-ai-last-result');
    var suggestionBox = document.getElementById('prtdft-prompt-suggestions');
    var suggestionHelp = document.getElementById('prtdft-prompt-help');
    var confirmModal = document.getElementById('prtdft-ai-confirm-modal');
    var confirmSummary = document.getElementById('prtdft-ai-confirm-summary');
    var confirmButton = document.getElementById('prtdft-ai-confirm');
    var cancelButton = document.getElementById('prtdft-ai-cancel');
    var suggestionState = {items: [], activeIndex: 0, replaceStart: 0, replaceEnd: 0, timer: null};
    var pendingAiResult = null;
    var localParseNonce = <?php echo wp_json_encode(wp_create_nonce('prtdft_local_parse_rules')); ?>;

    function describeRule(rule) {
        if (!rule || typeof rule !== 'object') {
            return 'Regola';
        }

        var type = rule.type ? String(rule.type) : '';
        var value = typeof rule.value === 'undefined' ? null : rule.value;
        var values = Array.isArray(rule.values) ? rule.values.map(function (item) {
            return String(item || '').trim();
        }).filter(Boolean) : [];
        var matchedTitles = Array.isArray(rule.matched_titles) ? rule.matched_titles.map(function (item) {
            return String(item || '').trim();
        }).filter(Boolean) : [];

        switch (type) {
            case 'disp0':
                return (parseInt(value || 0, 10) === 2) ? 'Escludi i prodotti con quantita 0' : 'Includi i prodotti con quantita 0';
            case 'exclude_out_of_stock':
                return 'Escludi i prodotti esauriti';
            case 'min_quantity':
                return 'Escludi i prodotti con quantita inferiore a ' + String(parseInt(value || 0, 10) || 0);
            case 'qty_positive':
                return 'Forza quantita positiva a ' + String(Math.max(1, parseInt(value || 0, 10) || 0)) + ' quando lo stock e 0';
            case 'qty_not_shopify':
                return 'Usa quantita positiva da gestionale esterno: ' + String(Math.max(1, parseInt(value || 0, 10) || 0));
            case 'shipping_fixed':
                return 'Usa spedizione fissa ' + Number(value || 0).toFixed(2);
            case 'no_variants':
                return 'Pubblica solo il prodotto principale senza varianti';
            case 'suffix':
                return 'Aggiungi suffisso ai link: ' + String(value || '');
            case 'category_append_gender':
            case 'gender_cat':
                return 'Aggiungi il genere alla categoria';
            case 'include_only_category':
                return 'Includi solo le categorie: ' + values.join(', ');
            case 'include_only_tag':
                return 'Includi solo i tag: ' + values.join(', ');
            case 'include_only_brand':
                return 'Includi solo i brand: ' + values.join(', ');
            case 'include_only_variant_ids':
                if (matchedTitles.length) {
                    return 'Includi solo i prodotti: ' + matchedTitles.join(', ');
                }
                return 'Includi solo le varianti ID: ' + values.join(', ');
            case 'price_range':
                return 'Includi solo i prodotti tra ' + Number(rule.min || 0).toFixed(2) + ' e ' + Number(rule.max || 0).toFixed(2);
            case 'min_price_only':
                return 'Includi solo i prodotti con prezzo da ' + Number(rule.min || 0).toFixed(2);
            case 'max_price_only':
                return 'Includi solo i prodotti con prezzo fino a ' + Number(rule.max || 0).toFixed(2);
            case 'partial_category':
                return 'Usa categoria parziale';
            case 'group_by_color':
                return 'Raggruppa le varianti per colore';
            case 'group_by_size':
                return 'Raggruppa le varianti per taglia';
            case 'include_weight_field_feed':
                return 'Includi il campo peso nel feed';
            case 'auto_exclude_tpz':
                return 'Escludi in automatico i prodotti piu cliccati e non venduti';
            case 'exclude_variant_ids':
                if (matchedTitles.length) {
                    return 'Escludi solo i prodotti: ' + matchedTitles.join(', ');
                }
                return 'Escludi le varianti ID: ' + values.join(', ');
            case 'exclude_category':
                return 'Escludi le categorie: ' + values.join(', ');
            case 'exclude_gender':
                return 'Escludi i generi: ' + values.join(', ');
            case 'exclude_tag':
                return 'Escludi i tag: ' + values.join(', ');
            case 'exclude_brand':
                return 'Escludi i brand: ' + values.join(', ');
            case 'exclude_word':
                return 'Escludi i prodotti con queste parole nel titolo: ' + values.join(', ');
            case 'exclude_category_min_variants':
                return 'Escludi le categorie ' + values.join(', ') + ' se hanno meno di ' + String(parseInt(rule.min_variants || 0, 10) || 0) + ' varianti';
            case 'custom_variant_title':
                return 'Per la variante ' + String(parseInt(rule.variant_id || 0, 10) || 0) + ' usa il titolo: ' + String(value || '');
            case 'custom_variant_category':
                return 'Per la variante ' + String(parseInt(rule.variant_id || 0, 10) || 0) + ' usa la categoria: ' + String(value || '');
            case 'price_per_unit':
                return 'Per la variante ' + String(parseInt(rule.variant_id || 0, 10) || 0) + ' usa prezzo per unita/divisore: ' + Number(value || 0).toFixed(2);
            case 'code_interno_sku':
                return 'Usa lo SKU come codice interno';
            case 'minsan_sku':
                return 'Usa lo SKU come minsan';
            case 'add_perc_price':
                return 'Aumenta il prezzo del ' + String(Number(value || 0).toFixed(2).replace(/\.?0+$/, '')) + '%';
            case 'add_perc_ship':
                return 'Aumenta la spedizione del ' + String(Number(value || 0).toFixed(2).replace(/\.?0+$/, '')) + '%';
            case 'include_size_in_title':
                return 'Aggiungi la taglia nel titolo';
            case 'include_color_in_title':
                return 'Aggiungi il colore nel titolo';
            case 'include_variant_title_in_title':
                return 'Aggiungi il titolo variante nel titolo';
            case 'include_weight_in_title':
                return 'Aggiungi il peso nel titolo';
            case 'title_in_description':
                return 'Usa il titolo come descrizione se la descrizione e vuota';
            case 'weight_title_format':
                return 'Formato peso nel titolo: unita ' + String(rule.unit || '') + ', divisore ' + String(rule.divisor || '');
            default:
                return rule.label ? String(rule.label) : (type || 'Regola');
        }
    }

    function parseRulesFromHidden() {
        try {
            var parsed = JSON.parse(hiddenRules.value || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    function submitUpdatedRules(rules) {
        if (!updateRulesForm || !updateRulesJson) {
            return;
        }
        updatePrompt.value = textarea ? textarea.value : '';
        updateRulesJson.value = JSON.stringify(rules);
        updateAiSummary.value = hiddenSummary.value || '';
        updateAiWarnings.value = hiddenWarnings.value || '[]';
        updateAiLast.value = hiddenLast.value || '';
        updateRulesForm.submit();
    }

    function closeConfirmModal() {
        if (!confirmModal) return;
        confirmModal.style.display = 'none';
        confirmModal.setAttribute('aria-hidden', 'true');
        pendingAiResult = null;
    }

    function aiRuleKey(rule) {
        if (!rule || typeof rule.type !== 'string' || !/^[a-z][a-z0-9_]*$/.test(rule.type)) return '';
        if (['custom_variant_title', 'custom_variant_category', 'price_per_unit'].indexOf(rule.type) < 0) return rule.type;
        var id = String(rule.variant_id || '');
        return /^[1-9][0-9]*$/.test(id) && Number.isSafeInteger(Number(id)) ? rule.type + ':' + id : '';
    }

    function previewChanges(result, current) {
        if (!result || !result.success || !Array.isArray(result.rules)) return null;
        var removals = result.remove_rules === undefined ? [] : result.remove_rules;
        if (!Array.isArray(removals) || (!result.rules.length && !removals.length)) return null;
        var seen = new Set();
        var removed = [];
        for (var rule of removals.concat(result.rules)) {
            var key = aiRuleKey(rule);
            if (!key || seen.has(key)) return null;
            seen.add(key);
        }
        for (var target of removals) {
            var matches = current.filter(function (existing) { return aiRuleKey(existing) === aiRuleKey(target); });
            if (matches.length !== 1) return null;
            removed.push(matches[0]);
        }
        return {added: result.rules, removed: removed};
    }

    function changeList(title, rules) {
        if (!rules.length) return '';
        return '<h3 style="margin-bottom:8px;">' + title + '</h3><ul class="prtdft-ai-modal-list">' +
            rules.map(function (rule) {
                var label = describeRule(rule);
                if (aiRuleKey(rule).indexOf(':') !== -1) label += ' (variante ' + rule.variant_id + ')';
                return '<li>' + escapeHtml(label) + '</li>';
            }).join('') + '</ul>';
    }

    function openConfirmModal(result) {
        if (!confirmModal || !confirmSummary) return;
        var changes = previewChanges(result, parseRulesFromHidden());
        var ruleOptions = changes && !changes.removed.length && Array.isArray(result.rule_options) ? result.rule_options : [];
        var html = '';
        if (changes) {
            html += changeList(changes.removed.length === 1 ? 'Filtro da rimuovere' : 'Filtri da rimuovere', changes.removed);
            html += changeList(changes.added.length === 1 ? 'Filtro da applicare' : 'Filtri da applicare', changes.added);
        }
        if (result.summary) {
            html += '<p style="margin-top:16px;"><strong>Riassunto:</strong> ' + escapeHtml(result.summary) + '</p>';
        }

        if (changes) {
            html += '<p>Vuoi applicare le modifiche al feed?</p>';
        } else {
            html += '<p>Nessuna modifica applicabile. Controlla i filtri attivi e riprova.</p>';
        }

        if (ruleOptions.length) {
            html += '<div class="prtdft-ai-choice-group">';
            html += '<p style="margin:0;">Scegli se escludere i prodotti con queste parole nel titolo oppure un singolo prodotto dalla lista dei risultati trovati.</p>';
            html += ruleOptions.map(function (option, index) {
                var checked = (result.selected_option ? result.selected_option === option.id : index === 0) ? ' checked' : '';
                var productChoices = Array.isArray(option.product_choices) ? option.product_choices : [];
                var selectHtml = '';
                if ((option.id || '') === 'specific_product' && productChoices.length) {
                    selectHtml = '<select class="prtdft-ai-choice-select" id="prtdft-ai-product-choice" name="prtdft-ai-product-choice">' +
                        productChoices.map(function (product) {
                            var label = String(product && product.title ? product.title : '');
                            if (product && product.is_exact) {
                                label += ' (corrispondenza esatta)';
                            }
                            return '<option value="' + escapeHtml(String(product && product.id ? product.id : '')) + '">' + escapeHtml(label) + '</option>';
                        }).join('') +
                    '</select>';
                }
                return '<div class="prtdft-ai-choice">' +
                    '<label>' +
                    '<input type="radio" name="prtdft-ai-rule-option" value="' + escapeHtml(option.id || '') + '"' + checked + '>' +
                    '<span>' +
                    '<span class="prtdft-ai-choice-title">' + escapeHtml(option.title || '') + '</span>' +
                    '<span class="prtdft-ai-choice-desc">' + escapeHtml(option.description || '') + '</span>' +
                    selectHtml +
                    '</span>' +
                    '</label>' +
                    '</div>';
            }).join('');
            html += '</div>';
        }

        confirmSummary.innerHTML = html || '<p>Nessuna regola riconosciuta.</p>';
        pendingAiResult = changes ? result : null;
        if (confirmButton) {
            confirmButton.disabled = !changes;
        }
        confirmModal.style.display = 'flex';
        confirmModal.setAttribute('aria-hidden', 'false');
    }

    function parsePromptLocally(prompt) {
        var body = new URLSearchParams();
        body.set('action', 'prtdft_local_parse_rules');
        body.set('security', localParseNonce);
        body.set('prompt', prompt);

        return fetch(ajaxurl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
            },
            credentials: 'same-origin',
            body: body.toString()
        }).then(function (res) {
            return res.json();
        });
    }

    function escapeHtml(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function hideSuggestions() {
        if (!suggestionBox) return;
        suggestionState.items = [];
        suggestionState.activeIndex = 0;
        suggestionBox.style.display = 'none';
        suggestionBox.innerHTML = '';
        if (suggestionHelp) suggestionHelp.style.display = 'none';
    }

    function renderSuggestions() {
        if (!suggestionBox || !suggestionState.items.length) {
            hideSuggestions();
            return;
        }

        suggestionBox.innerHTML = suggestionState.items.map(function (item, index) {
            var cls = 'prtdft-prompt-suggestion' + (index === suggestionState.activeIndex ? ' is-active' : '');
            return '<div class="' + cls + '" data-index="' + index + '">' + escapeHtml(item) + '</div>';
        }).join('');
        suggestionBox.style.display = 'block';
        if (suggestionHelp) suggestionHelp.style.display = 'block';

        suggestionBox.querySelectorAll('.prtdft-prompt-suggestion').forEach(function (node) {
            node.addEventListener('mousedown', function (event) {
                event.preventDefault();
                suggestionState.activeIndex = parseInt(this.getAttribute('data-index') || '0', 10) || 0;
                applySuggestion();
            });
        });
    }

    function applySuggestion() {
        if (!textarea || !suggestionState.items.length) return;

        var value = textarea.value;
        var selected = suggestionState.items[suggestionState.activeIndex] || suggestionState.items[0];
        var before = value.slice(0, suggestionState.replaceStart);
        var after = value.slice(suggestionState.replaceEnd);

        textarea.value = before + selected + after;
        var caret = (before + selected).length;
        textarea.focus();
        textarea.setSelectionRange(caret, caret);
        hideSuggestions();
    }

    function getSuggestionContext() {
        if (!textarea) return null;

        var caret = textarea.selectionStart || 0;
        var before = textarea.value.slice(0, caret);
        var match = before.match(/\b(?:prodotto|prodotti|variante|varianti|articolo|articoli)\s+([^,\n]*)$/i);

        if (!match) return null;

        var query = String(match[1] || '').trim();
        if (query.length < 2) return null;

        return {
            query: query,
            replaceStart: before.length - match[1].length,
            replaceEnd: caret
        };
    }

    function fetchSuggestions() {
        var context = getSuggestionContext();
        if (!context) {
            hideSuggestions();
            return;
        }

        suggestionState.replaceStart = context.replaceStart;
        suggestionState.replaceEnd = context.replaceEnd;

        var url = ajaxurl + '?action=prtdft_product_suggestions&security=' + encodeURIComponent(<?php echo wp_json_encode(wp_create_nonce('prtdft_product_suggestions')); ?>) + '&q=' + encodeURIComponent(context.query);

        fetch(url, { credentials: 'same-origin' })
            .then(function (res) { return res.json(); })
            .then(function (result) {
                var items = (result && result.success && result.data && Array.isArray(result.data.suggestions)) ? result.data.suggestions : [];
                suggestionState.items = items;
                suggestionState.activeIndex = 0;
                renderSuggestions();
            })
            .catch(function () {
                hideSuggestions();
            });
    }

    if (textarea && suggestionBox) {
        textarea.addEventListener('input', function () {
            if (suggestionState.timer) {
                clearTimeout(suggestionState.timer);
            }
            suggestionState.timer = setTimeout(fetchSuggestions, 180);
        });

        textarea.addEventListener('keydown', function (event) {
            if (!suggestionState.items.length || suggestionBox.style.display === 'none') {
                return;
            }

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                suggestionState.activeIndex = (suggestionState.activeIndex + 1) % suggestionState.items.length;
                renderSuggestions();
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                suggestionState.activeIndex = (suggestionState.activeIndex - 1 + suggestionState.items.length) % suggestionState.items.length;
                renderSuggestions();
            } else if (event.key === 'Enter') {
                event.preventDefault();
                applySuggestion();
            } else if (event.key === 'Escape') {
                hideSuggestions();
            }
        });

        textarea.addEventListener('blur', function () {
            setTimeout(hideSuggestions, 150);
        });

        textarea.addEventListener('focus', function () {
            if (textarea.value.trim() !== '') {
                fetchSuggestions();
            }
        });
    }

    document.querySelectorAll('.prtdft-example').forEach(function (button) {
        button.addEventListener('click', function () {
            var value = this.getAttribute('data-value') || '';
            if (!textarea) return;
            if (textarea.value.trim() !== '') textarea.value = textarea.value.replace(/\s+$/, '') + "\n" + value;
            else textarea.value = value;
            textarea.focus();
        });
    });

    document.querySelectorAll('.prtdft-filter-remove').forEach(function (button) {
        button.addEventListener('click', function () {
            var index = parseInt(this.getAttribute('data-rule-index') || '-1', 10);
            var rules = parseRulesFromHidden();

            if (index < 0 || index >= rules.length) {
                return;
            }

            rules.splice(index, 1);
            hiddenRules.value = JSON.stringify(rules);
            submitUpdatedRules(rules);
        });
    });

    if (cancelButton) {
        cancelButton.addEventListener('click', function () {
            aiButton.disabled = false;
            aiStatus.textContent = '';
            closeConfirmModal();
        });
    }

    if (confirmModal) {
        confirmModal.addEventListener('click', function (event) {
            if (event.target === confirmModal) {
                aiButton.disabled = false;
                aiStatus.textContent = '';
                closeConfirmModal();
            }
        });
    }

    if (confirmButton) {
        confirmButton.addEventListener('click', function () {
            if (!pendingAiResult || !applyAiForm || !applyResult) {
                return;
            }
            var resultToApply = pendingAiResult;
            var selectedOptionNode = confirmSummary ? confirmSummary.querySelector('input[name="prtdft-ai-rule-option"]:checked') : null;
            if (selectedOptionNode && Array.isArray(pendingAiResult.rule_options)) {
                var selectedOption = pendingAiResult.rule_options.find(function (option) {
                    return option && option.id === selectedOptionNode.value;
                });
                if (selectedOption && Array.isArray(selectedOption.rules)) {
                    var selectedRules = selectedOption.rules;
                    if (selectedOption.id === 'specific_product') {
                        var productSelect = confirmSummary ? confirmSummary.querySelector('#prtdft-ai-product-choice') : null;
                        var productChoices = Array.isArray(selectedOption.product_choices) ? selectedOption.product_choices : [];
                        var selectedProductId = productSelect ? parseInt(productSelect.value || '0', 10) : 0;
                        var selectedProduct = productChoices.find(function (product) {
                            return product && parseInt(product.id || '0', 10) === selectedProductId;
                        }) || productChoices[0];

                        if (selectedProduct && selectedProduct.id) {
                            selectedRules = [{
                                type: 'exclude_variant_ids',
                                values: [parseInt(selectedProduct.id, 10)],
                                matched_titles: [String(selectedProduct.title || '')],
                                matched_products: [selectedProduct]
                            }];
                        }
                    }
                    resultToApply = Object.assign({}, pendingAiResult, {
                        rules: selectedRules,
                        summary: selectedOption.summary || pendingAiResult.summary,
                        selected_option: selectedOption.id
                    });
                }
            }
            applyPrompt.value = textarea ? textarea.value : '';
            applyResult.value = JSON.stringify(resultToApply);
            aiStatus.textContent = 'Salvataggio delle modifiche...';
            applyAiForm.submit();
        });
    }

    if (!aiButton || !textarea) {
        return;
    }

    aiButton.addEventListener('click', function () {
        var prompt = textarea.value.trim();
        if (!prompt) {
            alert('Scrivi prima un prompt.');
            return;
        }

        aiButton.disabled = true;
        aiStatus.textContent = 'Interpretazione in corso...';

        parsePromptLocally(prompt)
        .then(function (localResult) {
            var hasLocalRules = localResult && localResult.success && Array.isArray(localResult.rules) && localResult.rules.length > 0;
            if (hasLocalRules) {
                return localResult;
            }

            return fetch(<?php echo wp_json_encode(trailingslashit($settings['api_base_url'] ?? PRTDFT_Plugin::CORRECT_API_BASE_URL) . 'parse_rules.php'); ?>, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-API-Token': <?php echo wp_json_encode((string)($settings['api_token'] ?? '')); ?>
                },
                body: JSON.stringify({
                    shop_id: <?php echo wp_json_encode((string)($settings['shop_id'] ?? '')); ?>,
                    prompt: prompt,
                    current_rules: JSON.parse(hiddenRules.value || '[]')
                })
            })
            .then(function (res) { return res.json(); })
            .catch(function () {
                return localResult || {};
            });
        })
        .then(function (result) {
            if (!result || !result.success) {
                throw new Error((result && (result.summary || result.message)) || 'Interpretazione del filtro non riuscita.');
            }
            aiStatus.textContent = previewChanges(result, parseRulesFromHidden()) ? 'Modifiche in attesa di conferma.' : '';
            openConfirmModal(result);
            if (!pendingAiResult) aiButton.disabled = false;
        })
        .catch(function (err) {
            aiButton.disabled = false;
            aiStatus.textContent = '';
            openConfirmModal({
                success: false,
                rules: [],
                summary: err && err.message ? err.message : 'Interpretazione del filtro non riuscita.'
            });
        });
    });
});
        <?php
        return trim((string) ob_get_clean());
    }

    private function input_text(int $type, string $key): string
    {
        $value = filter_input($type, $key, FILTER_DEFAULT, FILTER_REQUIRE_SCALAR);
        return is_string($value) ? $value : '';
    }

    private function input_plain(int $type, string $key): string
    {
        $value = $this->input_text($type, $key);
        return $value !== '' ? sanitize_text_field(wp_unslash($value)) : '';
    }

    private function input_textarea(int $type, string $key): string
    {
        $value = $this->input_text($type, $key);
        return $value !== '' ? sanitize_textarea_field(wp_unslash($value)) : '';
    }


private function describe_rule(array $rule): string
{
    $type = (string)($rule['type'] ?? '');
    $value = $rule['value'] ?? null;
    $values = isset($rule['values']) && is_array($rule['values']) ? array_values(array_filter(array_map('strval', $rule['values']), static function ($v) {
        return trim($v) !== '';
    })) : [];
    $matchedTitles = isset($rule['matched_titles']) && is_array($rule['matched_titles']) ? array_values(array_filter(array_map('strval', $rule['matched_titles']), static function ($v) {
        return trim($v) !== '';
    })) : [];

    switch ($type) {
        case 'disp0':
            return ((int)$value === 2) ? 'Escludi i prodotti con quantità 0' : 'Includi i prodotti con quantità 0';
        case 'exclude_out_of_stock':
            return 'Escludi i prodotti esauriti';
        case 'min_quantity':
            return 'Escludi i prodotti con quantità inferiore a ' . (int)$value;
        case 'qty_positive':
            return 'Forza quantità positiva a ' . max(1, (int)$value) . ' quando lo stock è 0';
        case 'qty_not_shopify':
            return 'Usa quantità positiva da gestionale esterno: ' . max(1, (int)$value);
        case 'shipping_fixed':
            return 'Usa spedizione fissa ' . number_format((float)$value, 2, '.', '');
        case 'no_variants':
            return 'Pubblica solo il prodotto principale senza varianti';
        case 'suffix':
            return 'Aggiungi suffisso ai link: ' . (string)$value;
        case 'category_append_gender':
        case 'gender_cat':
            return 'Aggiungi il genere alla categoria';
        case 'include_only_category':
            return 'Includi solo le categorie: ' . implode(', ', $values);
        case 'include_only_tag':
            return 'Includi solo i tag: ' . implode(', ', $values);
        case 'include_only_brand':
            return 'Includi solo i brand: ' . implode(', ', $values);
        case 'include_only_variant_ids':
            if (!empty($matchedTitles)) {
                return 'Includi solo i prodotti: ' . implode(', ', $matchedTitles);
            }
            return 'Includi solo le varianti ID: ' . implode(', ', $values);
        case 'price_range':
            return 'Includi solo i prodotti tra ' . number_format((float)($rule['min'] ?? 0), 2, '.', '') . ' e ' . number_format((float)($rule['max'] ?? 0), 2, '.', '');
        case 'min_price_only':
            return 'Includi solo i prodotti con prezzo da ' . number_format((float)($rule['min'] ?? 0), 2, '.', '');
        case 'max_price_only':
            return 'Includi solo i prodotti con prezzo fino a ' . number_format((float)($rule['max'] ?? 0), 2, '.', '');
        case 'partial_category':
            return 'Usa categoria parziale';
        case 'group_by_color':
            return 'Raggruppa le varianti per colore';
        case 'group_by_size':
            return 'Raggruppa le varianti per taglia';
        case 'include_weight_field_feed':
            return 'Includi il campo peso nel feed';
        case 'auto_exclude_tpz':
            return 'Escludi in automatico i prodotti più cliccati e non venduti';
        case 'exclude_variant_ids':
            if (!empty($matchedTitles)) {
                return 'Escludi solo i prodotti: ' . implode(', ', $matchedTitles);
            }
            return 'Escludi le varianti ID: ' . implode(', ', $values);
        case 'exclude_category':
            return 'Escludi le categorie: ' . implode(', ', $values);
        case 'exclude_gender':
            return 'Escludi i generi: ' . implode(', ', $values);
        case 'exclude_tag':
            return 'Escludi i tag: ' . implode(', ', $values);
        case 'exclude_brand':
            return 'Escludi i brand: ' . implode(', ', $values);
        case 'exclude_word':
            return 'Escludi i prodotti con queste parole nel titolo: ' . implode(', ', $values);
        case 'exclude_category_min_variants':
            return 'Escludi le categorie ' . implode(', ', $values) . ' se hanno meno di ' . (int)($rule['min_variants'] ?? 0) . ' varianti';
        case 'custom_variant_title':
            return 'Per la variante ' . (int)($rule['variant_id'] ?? 0) . ' usa il titolo: ' . (string)$value;
        case 'custom_variant_category':
            return 'Per la variante ' . (int)($rule['variant_id'] ?? 0) . ' usa la categoria: ' . (string)$value;
        case 'price_per_unit':
            return 'Per la variante ' . (int)($rule['variant_id'] ?? 0) . ' usa prezzo per unità/divisore: ' . number_format((float)$value, 2, '.', '');
        case 'code_interno_sku':
            return 'Usa lo SKU come codice interno';
        case 'minsan_sku':
            return 'Usa lo SKU come minsan';
        case 'add_perc_price':
            return 'Aumenta il prezzo del ' . rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.') . '%';
        case 'add_perc_ship':
            return 'Aumenta la spedizione del ' . rtrim(rtrim(number_format((float)$value, 2, '.', ''), '0'), '.') . '%';
        case 'include_size_in_title':
            return 'Aggiungi la taglia nel titolo';
        case 'include_color_in_title':
            return 'Aggiungi il colore nel titolo';
        case 'include_variant_title_in_title':
            return 'Aggiungi il titolo variante nel titolo';
        case 'include_weight_in_title':
            return 'Aggiungi il peso nel titolo';
        case 'title_in_description':
            return 'Usa il titolo come descrizione se la descrizione è vuota';
        case 'weight_title_format':
            return 'Formato peso nel titolo: unità ' . (string)($rule['unit'] ?? '') . ', divisore ' . (string)($rule['divisor'] ?? '');
        default:
            return !empty($rule['label']) ? (string)$rule['label'] : ($type !== '' ? $type : 'Regola');
    }
}

private function active_filters_descriptions(array $rules): array
{
    $out = [];
    foreach ($rules as $rule) {
        if (!is_array($rule)) {
            continue;
        }
        $desc = $this->describe_rule($rule);
        if ($desc !== '') {
            $out[] = $desc;
        }
    }
    return $out;
}


    public function preview_ai_rules(array $result, array $current): ?array
    {
        if (!$this->valid_ai_changes($result, $current)) return null;
        $remove = $result['remove_rules'] ?? [];
        $lines = [];
        foreach ($remove as $target) {
            foreach ($current as $rule) {
                if ($this->merge_rule_key($rule) === $this->merge_rule_key($target)) {
                    $lines[] = 'Da rimuovere — ' . $this->describe_rule($rule);
                }
            }
        }
        foreach ($result['rules'] as $rule) {
            $lines[] = 'Da applicare — ' . $this->describe_rule($rule);
        }
        $rules = $this->remove_rules_from_existing($current, $remove);
        if ($result['rules']) $rules = $this->merge_rules($rules, $result['rules']);
        return ['rules' => $rules, 'summary' => implode("\n", $lines)];
    }

    // Validate the entire proposal before changing any saved rule.
    private function valid_ai_changes(array $result, array $current): bool
    {
        $add = $result['rules'] ?? null;
        $remove = array_key_exists('remove_rules', $result) ? $result['remove_rules'] : [];
        if (empty($result['success']) || !is_array($add) || !is_array($remove) || (!$add && !$remove)) {
            return false;
        }
        $seen = [];
        foreach (array_merge($remove, $add) as $rule) {
            if (!is_array($rule) || !is_string($rule['type'] ?? null) || !preg_match('/^[a-z][a-z0-9_]*$/D', $rule['type'])) {
                return false;
            }
            if (in_array($rule['type'], ['custom_variant_title', 'custom_variant_category', 'price_per_unit'], true)) {
                $id = $rule['variant_id'] ?? null;
                if ((!is_int($id) && !is_string($id)) || !preg_match('/^[1-9][0-9]*$/D', (string)$id) || (int)$id > 9007199254740991) {
                    return false;
                }
            }
            $key = $this->merge_rule_key($rule);
            if (isset($seen[$key])) return false;
            $seen[$key] = true;
        }
        foreach ($remove as $target) {
            $matches = 0;
            foreach ($current as $rule) {
                if (is_array($rule) && $this->merge_rule_key($rule) === $this->merge_rule_key($target)) ++$matches;
            }
            if ($matches !== 1) return false;
        }
        return true;
    }

    private function merge_rule_key(array $rule): string
    {
        $type = trim((string)($rule['type'] ?? ''));
        if ($type === '') {
            return '';
        }

        if (in_array($type, ['custom_variant_title', 'custom_variant_category', 'price_per_unit'], true)) {
            return $type . ':' . (int)($rule['variant_id'] ?? 0);
        }

        return $type;
    }


private function remove_rules_from_existing(array $existingRules, array $removeRules): array
{
    if (empty($removeRules)) {
        return array_values($existingRules);
    }

    $removeKeys = [];
    foreach ($removeRules as $rule) {
        if (!is_array($rule)) {
            continue;
        }
        $key = $this->merge_rule_key($rule);
        if ($key !== '') {
            $removeKeys[$key] = true;
        }
    }

    if (empty($removeKeys)) {
        return array_values($existingRules);
    }

    $kept = [];
    foreach ($existingRules as $rule) {
        if (!is_array($rule)) {
            continue;
        }
        $key = $this->merge_rule_key($rule);
        if ($key === '' || !isset($removeKeys[$key])) {
            $kept[] = $rule;
        }
    }

    return array_values($kept);
}

    public function merge_rules(array $existingRules, array $newRules): array
    {
        $merged = [];
        $indexByKey = [];

        foreach ($existingRules as $rule) {
            if (!is_array($rule)) {
                continue;
            }
            $key = $this->merge_rule_key($rule);
            if ($key === '') {
                continue;
            }
            if (!isset($indexByKey[$key])) {
                $indexByKey[$key] = count($merged);
                $merged[] = $rule;
            }
        }

        foreach ($newRules as $rule) {
            if (!is_array($rule)) {
                continue;
            }
            $key = $this->merge_rule_key($rule);
            if ($key === '') {
                continue;
            }
            if (isset($indexByKey[$key])) {
                $merged[$indexByKey[$key]] = $rule;
            } else {
                $indexByKey[$key] = count($merged);
                $merged[] = $rule;
            }
        }

        return array_values($merged);
    }

    private function current_settings(): array
    {
        $settings = get_option('prtdft_settings', []);
        return is_array($settings) ? $settings : [];
    }

    private function save_settings(array $settings): void
    {
        update_option('prtdft_settings', $this->sanitize($settings), false);
    }

    private function normalize_text(string $value): string
    {
        if (function_exists('mb_strtolower')) {
            $value = mb_strtolower($value, 'UTF-8');
        } else {
            $value = strtolower($value);
        }

        $value = strtr($value, ['à'=>'a','á'=>'a','è'=>'e','é'=>'e','ì'=>'i','í'=>'i','ò'=>'o','ó'=>'o','ù'=>'u','ú'=>'u']);
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    private function resolve_product_rule_from_prompt(string $prompt): ?array
    {
        $matches = [];
        if (
            !preg_match('/^\s*(escludi|includi)\s+(?:solo\s+)?(?:il|lo|la|i|gli|le)?\s*(?:prodotto|prodotti|offerta|offerte|articolo|articoli)\s+con\s+titolo\s+(.+?)\s*$/iu', $prompt, $matches) &&
            !preg_match('/^\s*(escludi|includi)\s+(?:solo\s+)?con\s+titolo\s+(.+?)\s*$/iu', $prompt, $matches)
        ) {
            return null;
        }

        $action = $this->normalize_text((string) ($matches[1] ?? ''));
        $requestedTitle = trim((string) ($matches[2] ?? ''));
        if ($requestedTitle === '') {
            return null;
        }

        $normalizedRequested = $this->normalize_text($requestedTitle);
        $products = wc_get_products([
            'status' => ['publish', 'private'],
            'limit' => 50,
            'return' => 'objects',
            'search' => $requestedTitle,
        ]);

        if (!is_array($products)) {
            $products = [];
        }

        $matchesById = [];
        $exactMatchesById = [];
        foreach ($products as $product) {
            if (!$product instanceof WC_Product) {
                continue;
            }

            $productName = trim((string) $product->get_name());
            $normalizedProductName = $this->normalize_text($productName);
            if ($productName !== '' && strpos($normalizedProductName, $normalizedRequested) !== false) {
                $matchesById[(int) $product->get_id()] = $productName;
                if ($normalizedProductName === $normalizedRequested) {
                    $exactMatchesById[(int) $product->get_id()] = $productName;
                }
            }

            if ($product->is_type('variable')) {
                foreach ($product->get_children() as $variationId) {
                    $variation = wc_get_product((int) $variationId);
                    if (!$variation instanceof WC_Product_Variation) {
                        continue;
                    }

                    $variationName = trim((string) $variation->get_name());
                    $normalizedVariationName = $this->normalize_text($variationName);
                    if ($variationName !== '' && strpos($normalizedVariationName, $normalizedRequested) !== false) {
                        $matchesById[(int) $variation->get_id()] = $variationName;
                        if ($normalizedVariationName === $normalizedRequested) {
                            $exactMatchesById[(int) $variation->get_id()] = $variationName;
                        }
                    }
                }
            }
        }

        if (empty($matchesById)) {
            return null;
        }

        $preferredMatches = !empty($exactMatchesById) ? $exactMatchesById : $matchesById;
        $ids = array_keys($preferredMatches);
        $titles = array_values($preferredMatches);
        $matchedProducts = [];
        foreach ($matchesById as $id => $title) {
            $matchedProducts[] = [
                'id' => (int) $id,
                'title' => $title,
                'is_exact' => isset($exactMatchesById[(int) $id]),
            ];
        }

        return [
            'type' => $action === 'includi' ? 'include_only_variant_ids' : 'exclude_variant_ids',
            'values' => $ids,
            'matched_titles' => $titles,
            'matched_products' => $matchedProducts,
            'label' => ($action === 'includi' ? 'Includi' : 'Escludi') . ' prodotto per titolo',
            '_requested_title' => $requestedTitle,
            '_requested_action' => $action,
        ];
    }

    public function build_local_parse_result(string $prompt): array
    {
        // Local keyword matches only produce additions. Send negations and mixed requests to the AI.
        $stockExclusion = preg_match('/^(?:rimuovi|non mostrare) (?:i |le )?(?:prodotti|offerte|articoli) [^;\r\n]*(?:stock|quantità|quantita)\s*(?:=|pari a)?\s*(?:0|zero)[.!]?$/iu', trim($prompt));
        if (!$stockExclusion && preg_match('/\b(?:rimuov\w*|togli\w*|elimin\w*|disattiv\w*|cancell\w*|leva|non\s+(?:aggiung\w*|us\w*|includ\w*|mostr\w*|metter\w*|vogli\w*|inserir\w*)|remove|disable|delete|undo|turn\s+off)\b/iu', $prompt)) {
            return ['success' => false, 'rules' => [], 'remove_rules' => [], 'summary' => '', 'warnings' => []];
        }
        $resolvedRule = $this->resolve_product_rule_from_prompt($prompt);
        $rules = $resolvedRule !== null ? [$resolvedRule] : PRTDFT_Rules::parse_prompt($prompt);
        if (empty($rules)) {
            return [
                'success' => false,
                'rules' => [],
                'remove_rules' => [],
                'summary' => 'Richiesta non mappabile con i tipi supportati senza ambiguita.',
                'warnings' => [],
            ];
        }

        $singleSummary = $this->describe_rule($rules[0]);
        $singleSummary = function_exists('mb_strtolower') ? mb_strtolower($singleSummary) : strtolower($singleSummary);
        $summary = count($rules) === 1
            ? 'Richiesta interpretata come ' . $singleSummary . '.'
            : 'Richiesta interpretata come applicazione di ' . count($rules) . ' filtri.';

        $result = [
            'success' => true,
            'rules' => $rules,
            'remove_rules' => [],
            'summary' => $summary,
            'warnings' => [],
        ];

        if (
            $resolvedRule !== null &&
            (($resolvedRule['_requested_action'] ?? '') === 'escludi') &&
            !empty($resolvedRule['_requested_title'])
        ) {
            $requestedTitle = (string) $resolvedRule['_requested_title'];
            $specificRule = $resolvedRule;
            $matchedProducts = isset($resolvedRule['matched_products']) && is_array($resolvedRule['matched_products']) ? $resolvedRule['matched_products'] : [];
            unset($specificRule['_requested_title'], $specificRule['_requested_action']);

            $genericRule = [
                'type' => 'exclude_word',
                'values' => [$requestedTitle],
                'label' => 'Escludi per titolo',
            ];

            $result['rules'] = [$specificRule];
            $result['summary'] = 'Scegli se escludere i prodotti con queste parole nel titolo oppure un singolo prodotto tra quelli trovati.';
            $result['rule_options'] = [
                [
                    'id' => 'title_match',
                    'title' => 'Parole nel titolo',
                    'description' => 'Escludi tutti i prodotti che contengono questo testo nel titolo.',
                    'rules' => [$genericRule],
                    'summary' => 'Filtro applicato in generale al titolo e puo coinvolgere piu prodotti.',
                ],
                [
                    'id' => 'specific_product',
                    'title' => 'Singolo prodotto',
                    'description' => 'Escludi un solo prodotto selezionandolo dalla lista dei risultati trovati.',
                    'rules' => [$specificRule],
                    'summary' => 'Filtro applicato al singolo prodotto selezionato.',
                    'product_choices' => $matchedProducts,
                ],
            ];
            $result['selected_option'] = 'title_match';
        }

        return $result;
    }

    private function normalize_parse_result($result, string $prompt): array
    {
        $fallback = $this->build_local_parse_result($prompt);
        if (!empty($fallback['success'])) {
            return $fallback;
        }

        if (is_array($result) && !empty($result['success']) && isset($result['rules']) && is_array($result['rules']) && !empty($result['rules'])) {
            return $result;
        }

        return is_array($result) ? $result : $fallback;
    }


    public function ajax_product_suggestions(): void
    {
        if (!PRTDFT_Billing::can_configure(true)) wp_die('Le configurazioni richiedono il piano con configurazioni e statistiche.', '', ['response' => 403]);
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json_error(['message' => 'Permessi insufficienti.'], 403);
        }

        check_ajax_referer('prtdft_product_suggestions', 'security');

        $term = trim($this->input_plain(INPUT_GET, 'q'));

        $termLength = function_exists('mb_strlen') ? mb_strlen($term) : strlen($term);
        if ($termLength < 2) {
            wp_send_json_success(['suggestions' => []]);
        }

        $needle = function_exists('mb_strtolower') ? mb_strtolower($term) : strtolower($term);
        $suggestions = [];
        $seen = [];

        $contains = static function (string $haystack, string $needle): bool {
            if ($needle === '') {
                return true;
            }

            if (function_exists('mb_stripos')) {
                return mb_stripos($haystack, $needle) !== false;
            }

            return stripos($haystack, $needle) !== false;
        };

        $pushSuggestion = static function (string $name) use (&$suggestions, &$seen, $needle, $contains): void {
            $name = trim(wp_strip_all_tags($name));
            if ($name === '') {
                return;
            }

            $key = function_exists('mb_strtolower') ? mb_strtolower($name) : strtolower($name);
            if (isset($seen[$key])) {
                return;
            }

            if (!$contains($key, $needle)) {
                return;
            }

            $seen[$key] = true;
            $suggestions[] = $name;
        };

        $products = wc_get_products([
            'status' => ['publish', 'private'],
            'limit' => 30,
            'orderby' => 'title',
            'order' => 'ASC',
            'search' => $term,
            'return' => 'objects',
        ]);

        if (!is_array($products)) {
            $products = [];
        }

        foreach ($products as $product) {
            if (!$product instanceof WC_Product) {
                continue;
            }

            $pushSuggestion((string) $product->get_name());

            if ($product->is_type('variable')) {
                foreach ($product->get_children() as $variationId) {
                    $variation = wc_get_product((int) $variationId);
                    if (!$variation instanceof WC_Product_Variation) {
                        continue;
                    }

                    $pushSuggestion((string) $variation->get_name());

                    if (count($suggestions) >= 8) {
                        break 2;
                    }
                }
            }

            if (count($suggestions) >= 8) {
                break;
            }
        }

        if (count($suggestions) < 8) {
            $fallbackIds = get_posts([
                'post_type' => 'product',
                'post_status' => ['publish', 'private'],
                'posts_per_page' => 20,
                's' => $term,
                'orderby' => 'title',
                'order' => 'ASC',
                'fields' => 'ids',
                'no_found_rows' => true,
                'suppress_filters' => false,
            ]);

            if (is_array($fallbackIds)) {
                foreach ($fallbackIds as $id) {
                    $product = wc_get_product((int) $id);
                    if (!$product instanceof WC_Product) {
                        continue;
                    }

                    $pushSuggestion((string) $product->get_name());

                    if ($product->is_type('variable')) {
                        foreach ($product->get_children() as $variationId) {
                            $variation = wc_get_product((int) $variationId);
                            if (!$variation instanceof WC_Product_Variation) {
                                continue;
                            }

                            $pushSuggestion((string) $variation->get_name());

                            if (count($suggestions) >= 8) {
                                break 2;
                            }
                        }
                    }

                    if (count($suggestions) >= 8) {
                        break;
                    }
                }
            }
        }

        wp_send_json_success(['suggestions' => array_slice($suggestions, 0, 8)]);
    }

    public function ajax_local_parse_rules(): void
    {
        if (!PRTDFT_Billing::can_configure(true)) wp_die('Le configurazioni richiedono il piano con configurazioni e statistiche.', '', ['response' => 403]);
        if (!current_user_can('manage_woocommerce')) {
            wp_send_json(['success' => false, 'message' => 'Permessi insufficienti.'], 403);
        }

        check_ajax_referer('prtdft_local_parse_rules', 'security');

        $prompt = trim($this->input_textarea(INPUT_POST, 'prompt'));
        $result = $this->build_local_parse_result($prompt);
        wp_send_json($result, !empty($result['success']) ? 200 : 422);
    }

    public function menu(): void
    {
        add_menu_page('Feed per Trovaprezzi', 'Feed per Trovaprezzi', 'manage_woocommerce', 'prtdev-product-feed-trovaprezzi', [$this, 'render'], 'dashicons-rss', 56);
    }

    public function register_settings(): void
    {
        register_setting('prtdft_settings_group', 'prtdft_settings', ['sanitize_callback' => [$this, 'sanitize']]);
    }

    private function encode_json_string($value, string $fallback = '[]'): string
    {
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        return is_string($json) ? $json : $fallback;
    }

    private function sanitize_json_string($value, string $fallback = '[]'): string
    {
        if (!is_string($value)) {
            return $fallback;
        }
        $value = trim(wp_unslash($value));
        if ($value === '') {
            return $fallback;
        }
        $decoded = json_decode($value, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $fallback;
        }
        return $this->encode_json_string($decoded, $fallback);
    }

    public function sanitize(array $input): array
    {
        $current = get_option('prtdft_settings', []);
        if (!is_array($current)) $current = [];
        if (($current['connected'] ?? 'no') === 'yes' && !PRTDFT_Billing::can_configure(true)) {
            foreach (['config_prompt','rules_json','ai_summary','ai_warnings_json','ai_last_result_json','utm_source'] as $key) {
                if (array_key_exists($key, $current)) $input[$key] = $current[$key];
                else unset($input[$key]);
            }
        }

        $apiBaseUrl = isset($input['api_base_url']) ? esc_url_raw((string)$input['api_base_url']) : ($current['api_base_url'] ?? PRTDFT_Plugin::CORRECT_API_BASE_URL);
        if ($apiBaseUrl === '' || rtrim($apiBaseUrl, '/') === 'https://www.prtdev.com/api') $apiBaseUrl = PRTDFT_Plugin::CORRECT_API_BASE_URL;

        $configPrompt = isset($input['config_prompt'])
            ? sanitize_textarea_field((string) wp_unslash($input['config_prompt']))
            : (isset($current['config_prompt']) ? sanitize_textarea_field((string) $current['config_prompt']) : '');

        $rulesJson = array_key_exists('rules_json', $input)
            ? $this->sanitize_json_string((string)$input['rules_json'], '[]')
            : (isset($current['rules_json']) ? (string)$current['rules_json'] : '[]');

        $aiWarningsJson = array_key_exists('ai_warnings_json', $input)
            ? $this->sanitize_json_string((string)$input['ai_warnings_json'], '[]')
            : (isset($current['ai_warnings_json']) ? (string)$current['ai_warnings_json'] : '[]');

        $aiLastResultJson = array_key_exists('ai_last_result_json', $input)
            ? $this->sanitize_json_string((string)$input['ai_last_result_json'], '')
            : (isset($current['ai_last_result_json']) ? (string)$current['ai_last_result_json'] : '');

        return [
            'api_base_url' => $apiBaseUrl,
            'shop_id' => isset($input['shop_id']) ? sanitize_text_field((string)$input['shop_id']) : ($current['shop_id'] ?? ''),
            'api_token' => isset($input['api_token']) ? sanitize_text_field((string)$input['api_token']) : ($current['api_token'] ?? ''),
            'utm_source' => isset($input['utm_source']) ? sanitize_text_field((string)$input['utm_source']) : ($current['utm_source'] ?? 'Trovaprezzi'),
            'feed_txt_url' => isset($input['feed_txt_url']) ? esc_url_raw((string)$input['feed_txt_url']) : ($current['feed_txt_url'] ?? ''),
            'feed_xml_url' => isset($input['feed_xml_url']) ? esc_url_raw((string)$input['feed_xml_url']) : ($current['feed_xml_url'] ?? ''),
            'connected' => isset($input['connected']) ? sanitize_text_field((string)$input['connected']) : ($current['connected'] ?? 'no'),
            'registered_domain' => isset($input['registered_domain']) ? sanitize_text_field((string)$input['registered_domain']) : ($current['registered_domain'] ?? ''),
            'last_sync_at' => isset($input['last_sync_at']) ? sanitize_text_field((string)$input['last_sync_at']) : ($current['last_sync_at'] ?? ''),
            'config_prompt' => $configPrompt,
            'rules_json' => $rulesJson,
            'ai_summary' => isset($input['ai_summary']) ? sanitize_textarea_field((string)wp_unslash($input['ai_summary'])) : (isset($current['ai_summary']) ? (string)$current['ai_summary'] : ''),
            'ai_warnings_json' => $aiWarningsJson,
            'ai_last_result_json' => $aiLastResultJson,
        ];
    }

    public function register_shop(): void
    {
        if (!current_user_can('manage_woocommerce')) wp_die('Permessi insufficienti.');
        check_admin_referer('prtdft_register_shop');

        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) $settings = [];
        $utm_source = $this->input_plain(INPUT_POST, 'utm_source');
        if ($utm_source === '') {
            $utm_source = (string) ($settings['utm_source'] ?? 'Trovaprezzi');
        }

        $payload = [
            'domain' => home_url(),
            'platform' => 'woocommerce',
            'utm_source' => $utm_source,
            'site_name' => get_bloginfo('name'),
        ];

        $result = PRTDFT_API::post('register.php', $payload, false);

        if (!empty($result['success'])) {
            $settings['utm_source'] = $utm_source;
            $settings['shop_id'] = (string)($result['shop_id'] ?? '');
            $settings['api_token'] = (string)($result['api_token'] ?? '');
            $settings['feed_txt_url'] = (string)($result['feed_txt_url'] ?? '');
            $settings['feed_xml_url'] = (string)($result['feed_xml_url'] ?? '');
            $settings['connected'] = 'yes';
            $settings['registered_domain'] = PRTDFT_Plugin::current_domain();
            $settings['last_sync_at'] = current_time('mysql');
            $settings['api_base_url'] = PRTDFT_Plugin::CORRECT_API_BASE_URL;
            if (!isset($settings['config_prompt'])) $settings['config_prompt'] = '';
            if (!isset($settings['rules_json'])) $settings['rules_json'] = '[]';
            if (!isset($settings['ai_summary'])) $settings['ai_summary'] = '';
            if (!isset($settings['ai_warnings_json'])) $settings['ai_warnings_json'] = '[]';
            if (!isset($settings['ai_last_result_json'])) $settings['ai_last_result_json'] = '';

            update_option('prtdft_settings', $settings, false);
            PRTDFT_Billing::clear_cache();

            $regenResult = PRTDFT_Plugin::dispatch_feed_regeneration_async($settings);
            if (!empty($regenResult['success'])) {
                wp_safe_redirect(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi&prtdft_notice=registered'));
                exit;
            }

            update_option('prtdft_regenerate_after_billing_activation', '1');
            $notice = !empty($regenResult['pending']) ? 'registered' : 'registered_pending';
            $redirect = admin_url('admin.php?page=prtdev-product-feed-trovaprezzi-billing&prtdft_notice=' . rawurlencode($notice));
            if (empty($regenResult['pending']) && !empty($regenResult['message'])) {
                $redirect = admin_url('admin.php?page=prtdev-product-feed-trovaprezzi-billing&prtdft_error=' . rawurlencode((string) $regenResult['message']));
            }

            wp_safe_redirect($redirect);
            exit;
        }

        $debug = 'URL: ' . ($result['debug_url'] ?? '') . ' | HTTP: ' . ($result['debug_http_code'] ?? '') . ' | BODY: ' . ($result['debug_body'] ?? ($result['message'] ?? 'Errore sconosciuto'));
        wp_safe_redirect(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi&prtdft_error=' . rawurlencode($debug)));
        exit;
    }

    // Legacy route kept for compatibility
    public function ai_parse_rules(): void
    {
        if (!PRTDFT_Billing::can_configure(true)) wp_die('Le configurazioni richiedono il piano con configurazioni e statistiche.', '', ['response' => 403]);
        if (!current_user_can('manage_woocommerce')) wp_die('Permessi insufficienti.');
        check_admin_referer('prtdft_ai_parse_rules');

        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) $settings = [];

        $prompt = trim($this->input_textarea(INPUT_POST, 'config_prompt'));
        if ($prompt === '') $prompt = trim((string)($settings['config_prompt'] ?? ''));

        $payload = [
            'shop_id' => (string)($settings['shop_id'] ?? ''),
            'prompt' => $prompt,
            'current_rules' => json_decode((string)($settings['rules_json'] ?? '[]'), true),
        ];

        $result = PRTDFT_API::post('parse_rules.php', $payload, true);
        $result = $this->normalize_parse_result($result, $prompt);
        $settings['config_prompt'] = $prompt;
        $settings['ai_last_result_json'] = $this->encode_json_string($result, '{}');

        if ($this->valid_ai_changes($result, $payload['current_rules'] ?? [])) {
            $existingRules = json_decode((string)($settings['rules_json'] ?? '[]'), true);
            if (!is_array($existingRules)) {
                $existingRules = [];
            }
            $removeRules = isset($result['remove_rules']) && is_array($result['remove_rules']) ? $result['remove_rules'] : [];
            $existingRules = $this->remove_rules_from_existing($existingRules, $removeRules);
            $mergedRules = $result['rules'] ? $this->merge_rules($existingRules, $result['rules']) : $existingRules;
            $settings['rules_json'] = $this->encode_json_string($mergedRules, '[]');
            $settings['ai_summary'] = isset($result['summary']) ? trim((string)$result['summary']) : '';
            $settings['ai_warnings_json'] = $this->encode_json_string(isset($result['warnings']) && is_array($result['warnings']) ? $result['warnings'] : [], '[]');
            update_option('prtdft_settings', $settings, false);
            PRTDFT_Plugin::dispatch_feed_regeneration_async($settings);
            wp_safe_redirect(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi&prtdft_notice=ai_parsed'));
            exit;
        }

        update_option('prtdft_settings', $settings, false);
        $msg = isset($result['message']) ? (string)$result['message'] : 'Interpretazione AI non riuscita.';
        wp_safe_redirect(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi&prtdft_error=' . rawurlencode($msg)));
        exit;
    }

    public function regenerate_feed(): void
    {
        if (!current_user_can('manage_woocommerce')) wp_die('Permessi insufficienti.');
        check_admin_referer('prtdft_regenerate_feed');
        $settings = get_option('prtdft_settings', []);
        if (!PRTDFT_Billing::is_fiscal_profile_completed(true)) {
            wp_safe_redirect(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi-billing&prtdft_error=' . rawurlencode("Completa prima l'anagrafica fiscale.")));
            exit;
        }
        if (!PRTDFT_Billing::is_subscription_active(true)) {
            wp_safe_redirect(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi-billing&prtdft_error=' . rawurlencode("Attiva prima l'abbonamento Stripe.")));
            exit;
        }
        if (is_array($settings)) PRTDFT_Plugin::dispatch_feed_regeneration_async($settings);
        wp_safe_redirect(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi&prtdft_notice=regeneration_started'));
        exit;
    }

    public function apply_ai_rules(): void
    {
        if (!PRTDFT_Billing::can_configure(true)) wp_die('Le configurazioni richiedono il piano con configurazioni e statistiche.', '', ['response' => 403]);
        if (!current_user_can('manage_woocommerce')) wp_die('Permessi insufficienti.');
        check_admin_referer('prtdft_apply_ai_rules');

        $settings = $this->current_settings();
        $prompt = trim($this->input_textarea(INPUT_POST, 'config_prompt'));
        if ($prompt === '') {
            $prompt = trim((string) ($settings['config_prompt'] ?? ''));
        }
        $parsedResult = json_decode($this->input_text(INPUT_POST, 'parsed_result_json'), true);

        $existingRules = json_decode((string)($settings['rules_json'] ?? '[]'), true);
        $revision = $this->input_text(INPUT_POST, 'rules_revision');
        if (!is_array($parsedResult) || !is_array($existingRules) || !$this->valid_ai_changes($parsedResult, $existingRules)
            || !hash_equals(hash('sha256', (string)($settings['rules_json'] ?? '[]')), $revision)) {
            wp_safe_redirect(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi&prtdft_error=' . rawurlencode('La proposta non è più applicabile. Genera di nuovo il filtro.')));
            exit;
        }
        $prunedRules = $this->remove_rules_from_existing($existingRules, $parsedResult['remove_rules'] ?? []);
        $mergedRules = $parsedResult['rules'] ? $this->merge_rules($prunedRules, $parsedResult['rules']) : $prunedRules;
        $settings['config_prompt'] = $prompt;
        $settings['rules_json'] = $this->encode_json_string($mergedRules, '[]');
        $settings['ai_summary'] = isset($parsedResult['summary']) ? trim((string) $parsedResult['summary']) : '';
        $settings['ai_warnings_json'] = $this->encode_json_string(isset($parsedResult['warnings']) && is_array($parsedResult['warnings']) ? $parsedResult['warnings'] : [], '[]');
        $settings['ai_last_result_json'] = $this->encode_json_string($parsedResult, '{}');

        $this->save_settings($settings);
        PRTDFT_Plugin::dispatch_feed_regeneration_async($settings);

        wp_safe_redirect(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi&prtdft_notice=ai_parsed'));
        exit;
    }

    public function update_rules(): void
    {
        if (!PRTDFT_Billing::can_configure(true)) wp_die('Le configurazioni richiedono il piano con configurazioni e statistiche.', '', ['response' => 403]);
        if (!current_user_can('manage_woocommerce')) wp_die('Permessi insufficienti.');
        check_admin_referer('prtdft_update_rules');

        $settings = $this->current_settings();
        $configPrompt = trim($this->input_textarea(INPUT_POST, 'config_prompt'));
        $settings['config_prompt'] = $configPrompt !== '' ? $configPrompt : (string) ($settings['config_prompt'] ?? '');
        $rulesJson = $this->input_text(INPUT_POST, 'rules_json');
        $aiSummary = $this->input_textarea(INPUT_POST, 'ai_summary');
        $warningsJson = $this->input_text(INPUT_POST, 'ai_warnings_json');
        $lastResultJson = $this->input_text(INPUT_POST, 'ai_last_result_json');
        $settings['rules_json'] = $this->sanitize_json_string($rulesJson !== '' ? $rulesJson : (string) ($settings['rules_json'] ?? '[]'), '[]');
        $settings['ai_summary'] = $aiSummary !== '' ? $aiSummary : (string) ($settings['ai_summary'] ?? '');
        $settings['ai_warnings_json'] = $this->sanitize_json_string($warningsJson !== '' ? $warningsJson : (string) ($settings['ai_warnings_json'] ?? '[]'), '[]');
        $settings['ai_last_result_json'] = $this->sanitize_json_string($lastResultJson !== '' ? $lastResultJson : (string) ($settings['ai_last_result_json'] ?? ''), '');

        $this->save_settings($settings);
        PRTDFT_Plugin::dispatch_feed_regeneration_async($settings);

        wp_safe_redirect(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi&prtdft_notice=regeneration_started'));
        exit;
    }



    private function render_onboarding(array $settings, bool $connected, array $billingStatus, array $profile): void
    {
        $subscription = isset($billingStatus['subscription']) && is_array($billingStatus['subscription']) ? $billingStatus['subscription'] : ['status' => 'inactive', 'can_generate_feed' => false];
        $estimate = isset($billingStatus['estimate']) && is_array($billingStatus['estimate']) ? $billingStatus['estimate'] : [
            'period_start' => '',
            'period_end' => '',
            'total_clicks' => 0,
            'billable_clicks' => 0,
            'total_amount' => 15,
        ];
        $fiscalCompleted = !empty($billingStatus['fiscal_profile_completed']);
        $subscriptionStatus = (string)($subscription['status'] ?? 'inactive');
        $activeLike = in_array($subscriptionStatus, ['trialing', 'active'], true);

        ?>
        <div style="max-width:920px;">
            <div class="prtdft-admin-card">
                <h2 style="margin-top:0;">Procedura guidata iniziale</h2>
                <?php PRTDFT_Billing_Admin::render_steps($connected, $fiscalCompleted, $activeLike, PRTDFT_Billing_Admin::resolve_step(0, $connected, $fiscalCompleted)); ?>
            </div>

            <?php if (!$connected) : ?>
                <div class="prtdft-admin-card" style="margin-top:20px;">
                    <h2 style="margin-top:0;">1. Collega il negozio</h2>
                    <p>Prima di tutto devi collegare il negozio a prtdev.com. Questo passaggio genera automaticamente i dati tecnici necessari e prepara il flusso di attivazione.</p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <input type="hidden" name="action" value="prtdft_register_shop">
                        <?php wp_nonce_field('prtdft_register_shop'); ?>
                        <p style="margin-top:16px;"><button type="submit" class="button button-primary button-large">Collega negozio</button></p>
                    </form>
                </div>
            <?php elseif (!$fiscalCompleted) : ?>
                <div id="prtdft-billing-app" style="max-width:920px;">
                    <div class="prtdft-admin-card" style="margin-top:20px;">
                        <h2 style="margin-top:0;">2. Inserisci i dati per la fatturazione</h2>
                        <p>Compila ora l'anagrafica fiscale obbligatoria. Appena i dati sono completi, la schermata successiva ti mostrera il riepilogo dell'abbonamento da sottoscrivere.</p>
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
            <?php else : ?>
                <div id="prtdft-billing-app" style="max-width:920px;">
                    <div class="prtdft-admin-card" style="margin-top:20px;">
                        <h2 style="margin-top:0;">3. Sottoscrivi l'abbonamento</h2>

                        <?php PRTDFT_Billing_Admin::render_plans($billingStatus); ?>

                        <div id="prtdft-subscription-status">
                            <p><strong>Stato attuale:</strong> <?php
                                if ($subscriptionStatus === 'trialing') {
                                    echo 'trialing (prova gratuita attiva)';
                                } elseif ($subscriptionStatus === 'active') {
                                    echo 'active';
                                } else {
                                    echo 'inactive';
                                }
                            ?></p>
                            <p><strong>Periodo corrente:</strong> <?php echo esc_html((string)($estimate['period_start'] ?? '-')); ?> -> <?php echo esc_html((string)($estimate['period_end'] ?? '-')); ?></p>
                            <p><strong>Feed abilitato:</strong> <?php echo !empty($subscription['can_generate_feed']) ? 'Si' : 'No'; ?></p>
                        </div>

                        <p style="margin-top:20px;">
                            <?php if (!$activeLike) : ?>
                                <button class="button button-primary button-large" id="prtdft-start-checkout">Attiva prova gratuita di 14 giorni</button>
                            <?php else : ?>
                                <button class="button button-primary button-large" id="prtdft-open-portal">Gestisci / Disdici abbonamento</button>
                            <?php endif; ?>
                        </p>
                    </div>
                </div>
            <?php endif; ?>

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

    /**
     * Mirror the native Plugins screen. Never change its policy or schedule updates.
     */
    private function render_update_invitation(): void
    {
        if (!current_user_can('update_plugins') || !current_user_can('activate_plugins')
            || (is_multisite() && !current_user_can('manage_network_plugins'))
            || !wp_is_auto_update_enabled_for_type('plugin')) {
            return;
        }

        $file = PRTDFT_Plugin::PLUGIN_BASENAME;
        if (in_array($file, (array) get_site_option('auto_update_plugins', []), true)) {
            return;
        }

        // WordPress does not offer a toggle until it knows the plugin supports updates.
        $updates = get_site_transient('update_plugins');
        $item = $updates->response[$file] ?? $updates->no_update[$file] ?? null;
        if (!$item) {
            return;
        }
        $payload = (object) wp_parse_args($item, [
            'id' => $file, 'slug' => 'prtdev-product-feed-trovaprezzi', 'plugin' => $file,
            'new_version' => '', 'url' => '', 'package' => '', 'icons' => [], 'banners' => [],
            'banners_rtl' => [], 'tested' => '', 'requires_php' => '', 'compatibility' => new stdClass(),
        ]);
        if (null !== wp_is_auto_update_forced_for_item('plugin', null, $payload)) {
            return;
        }

        $url = add_query_arg('s', 'prtdev-product-feed-trovaprezzi', self_admin_url('plugins.php'));
        if (is_multisite()) {
            $url = add_query_arg('s', 'prtdev-product-feed-trovaprezzi', network_admin_url('plugins.php'));
        }
        $key = 'prtdft-update-tip-' . wp_hash(get_current_blog_id() . ':' . get_current_user_id());
        wp_enqueue_script('prtdft-update-tip', PRTDFT_PLUGIN_URL . 'assets/js/update-tip.js', [], PRTDFT_PLUGIN_VERSION, true);
        ?>
        <div id="prtdft-update-tip" class="notice notice-info inline is-dismissible" data-dismiss-key="<?php echo esc_attr($key); ?>">
            <p>
                <?php esc_html_e('Per tenere aggiornato Feed per Trovaprezzi, nella pagina Plugin scegli “Abilita gli aggiornamenti automatici” accanto al plugin. Puoi disabilitarli in qualsiasi momento.', 'prtdev-product-feed-trovaprezzi'); ?>
                <a href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Apri la pagina Plugin', 'prtdev-product-feed-trovaprezzi'); ?><span class="screen-reader-text"> <?php esc_html_e('(si apre in una nuova scheda)', 'prtdev-product-feed-trovaprezzi'); ?></span></a>
            </p>
        </div>
        <?php
    }

    public function render(): void
    {
        if (!current_user_can('manage_woocommerce')) return;

        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) $settings = [];
        $connected = ($settings['connected'] ?? 'no') === 'yes';
        $billingStatus = $connected ? PRTDFT_Billing::status(true) : ['success' => false, 'subscription' => ['status' => 'inactive', 'can_generate_feed' => false]];
        $profile = $connected ? PRTDFT_Billing::profile(true) : ['success' => false, 'profile' => null, 'is_completed' => false];
        $billingActive = $connected && !empty($billingStatus['success']) && !empty($billingStatus['subscription']['can_generate_feed']);
        $billingNeedsFiscal = $connected && empty($billingStatus['fiscal_profile_completed']);
        $showOnboardingOnly = (!$connected) || $billingNeedsFiscal || !$billingActive;
        if (!$showOnboardingOnly && !empty($billingStatus['can_configure'])) {
            $this->render_update_invitation();
            PRTDFT_Workspace::render();
            return;
        }
        $prompt = (string)($settings['config_prompt'] ?? '');
        $rules = PRTDFT_Rules::get_rules_from_settings($settings);
        $activeFilters = $this->active_filters_descriptions($rules);
        $examples = PRTDFT_Rules::examples();
        ?>
        <div class="wrap prtdft-admin-wrap">
            <h1>Feed per Trovaprezzi</h1>
            <?php $this->render_update_invitation(); ?>
            <?php $settingsUpdated = filter_input(INPUT_GET, 'settings-updated', FILTER_DEFAULT, FILTER_REQUIRE_SCALAR); ?>
            <?php if (is_string($settingsUpdated) && $settingsUpdated !== '') : ?><div class="notice notice-success is-dismissible"><p>Impostazioni salvate.</p></div><?php endif; ?>
            <?php $ftpNotice = filter_input(INPUT_GET, 'prtdft_notice', FILTER_DEFAULT, FILTER_REQUIRE_SCALAR); ?>
            <?php if (is_string($ftpNotice) && $ftpNotice !== '') : ?><div class="notice notice-success is-dismissible"><p><?php
                $notice = sanitize_text_field(wp_unslash($ftpNotice));
                if ($notice === 'registered') echo esc_html('Negozio collegato correttamente. Feed in rigenerazione.');
                elseif ($notice === 'regeneration_started') echo esc_html('Rigenerazione feed avviata.');
                elseif ($notice === 'ai_parsed') echo esc_html('Prompt interpretato con AI. Regole aggiornate e feed in rigenerazione.');
                else echo esc_html('Operazione completata.');
            ?></p></div><?php endif; ?>
            <?php $ftpError = filter_input(INPUT_GET, 'prtdft_error', FILTER_DEFAULT, FILTER_REQUIRE_SCALAR); ?>
            <?php if (is_string($ftpError) && $ftpError !== '') : ?><div class="notice notice-error is-dismissible"><p style="word-break:break-word;"><?php echo esc_html(sanitize_text_field(wp_unslash($ftpError))); ?></p></div><?php endif; ?>
            <?php if ($connected && $billingNeedsFiscal) : ?><div class="notice notice-warning"><p>Completa prima l'anagrafica fiscale dalla sezione <a href="<?php echo esc_url(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi-billing')); ?>">Abbonamento</a>. Il feed non verra generato finche il profilo fiscale non e completo.</p></div><?php endif; ?>
            <?php if ($connected && !$billingNeedsFiscal && !$billingActive) : ?><div class="notice notice-warning"><p>Attiva prima l'abbonamento Stripe dalla sezione <a href="<?php echo esc_url(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi-billing')); ?>">Abbonamento</a>. Il feed non verra generato finche l'abbonamento non e attivo.</p></div><?php endif; ?>

            <?php if ($showOnboardingOnly) { $this->render_onboarding($settings, $connected, $billingStatus, $profile); echo '</div>'; return; } ?>
            <?php if (empty($billingStatus['can_configure'])) : ?>
                <div class="prtdft-admin-card">
                    <h2>Trasmissione e aggiornamenti feed</h2>
                    <p>Il feed continua ad aggiornarsi con le configurazioni salvate. Il tuo piano non prevede nuovi costi per click.</p>
                    <p>La modifica delle configurazioni, l'assistente e le statistiche richiedono il piano completo.</p>
                    <?php foreach (['feed_txt_url' => 'Feed TXT', 'feed_xml_url' => 'Feed XML'] as $key => $label) : ?>
                        <?php if (!empty($settings[$key])) : ?><p><?php echo esc_html($label); ?><br><a href="<?php echo esc_url($settings[$key]); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($settings[$key]); ?></a></p><?php endif; ?>
                    <?php endforeach; ?>
                    <p>Ultima sincronizzazione <?php echo esc_html($settings['last_sync_at'] ?? ''); ?></p>
                    <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=prtdev-product-feed-trovaprezzi-billing')); ?>">Gestisci il piano</a>
                </div>
            </div>
            <?php return; endif; ?>


            <div class="prtdft-admin-grid">
                <div class="prtdft-admin-card">
                    <h2 style="margin-top:0;">Configurazione feed</h2>
                    <p>Scrivi in linguaggio naturale. Il plugin interpreta il testo, ti mostra la regola riconosciuta e la applica al feed solo dopo la tua conferma.</p>

                    <h3>Filtri attivi applicati al feed</h3>
                    <?php if (!empty($activeFilters)) : ?>
                        <div class="prtdft-filter-list" id="prtdft-active-filters">
                            <?php foreach ($rules as $index => $rule) : ?>
                                <div class="prtdft-filter-chip" data-rule-index="<?php echo esc_attr((string) $index); ?>">
                                    <span class="prtdft-filter-chip-text"><?php echo esc_html($this->describe_rule($rule)); ?></span>
                                    <button type="button" class="prtdft-filter-remove" data-rule-index="<?php echo esc_attr((string) $index); ?>" aria-label="Rimuovi filtro">&times;</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else : ?>
                        <p id="prtdft-no-active-filters">Nessun filtro attivo applicato al feed.</p>
                    <?php endif; ?>

                    <form id="prtdft-main-form" method="post" action="options.php" style="margin-bottom:12px;">
                        <?php settings_fields('prtdft_settings_group'); ?>
                        <?php foreach (['api_base_url','shop_id','api_token','utm_source','feed_txt_url','feed_xml_url','connected','last_sync_at'] as $key) : ?>
                            <input type="hidden" name="prtdft_settings[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr((string)($settings[$key] ?? '')); ?>">
                        <?php endforeach; ?>
                        <textarea id="prtdft-config-prompt" name="prtdft_settings[config_prompt]" rows="10" style="width:100%;font-family:inherit;"><?php echo esc_textarea($prompt); ?></textarea>
                        <div class="prtdft-prompt-autocomplete">
                            <div id="prtdft-prompt-suggestions" class="prtdft-prompt-suggestions"></div>
                            <div id="prtdft-prompt-help" class="prtdft-prompt-help">Premi Enter per inserire il prodotto suggerito.</div>
                        </div>
                        <input type="hidden" name="prtdft_settings[rules_json]" id="prtdft-rules-json-hidden" value="<?php echo esc_attr((string)($settings['rules_json'] ?? '[]')); ?>">
                        <input type="hidden" name="prtdft_settings[ai_summary]" id="prtdft-ai-summary-hidden" value="<?php echo esc_attr((string)($settings['ai_summary'] ?? '')); ?>">
                        <input type="hidden" name="prtdft_settings[ai_warnings_json]" id="prtdft-ai-warnings-hidden" value="<?php echo esc_attr((string)($settings['ai_warnings_json'] ?? '[]')); ?>">
                        <input type="hidden" name="prtdft_settings[ai_last_result_json]" id="prtdft-ai-last-result-hidden" value="<?php echo esc_attr((string)($settings['ai_last_result_json'] ?? '')); ?>">
                        <p style="margin:10px 0 0 0;">
                            <button type="submit" class="button">Salva testo</button>
                            <button type="button" id="prtdft-ai-button" class="button button-primary">Genera filtro</button>
                            <span id="prtdft-ai-status" style="margin-left:8px;"></span>
                        </p>
                    </form>

                    <form id="prtdft-apply-ai-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:none;">
                        <input type="hidden" name="action" value="prtdft_apply_ai_rules">
                        <?php wp_nonce_field('prtdft_apply_ai_rules'); ?>
                        <input type="hidden" name="rules_revision" value="<?php echo esc_attr(hash('sha256', (string)($settings['rules_json'] ?? '[]'))); ?>">
                        <input type="hidden" name="config_prompt" id="prtdft-apply-prompt" value="<?php echo esc_attr($prompt); ?>">
                        <input type="hidden" name="parsed_result_json" id="prtdft-apply-result" value="">
                    </form>

                    <form id="prtdft-update-rules-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:none;">
                        <input type="hidden" name="action" value="prtdft_update_rules">
                        <?php wp_nonce_field('prtdft_update_rules'); ?>
                        <input type="hidden" name="config_prompt" id="prtdft-update-prompt" value="<?php echo esc_attr($prompt); ?>">
                        <input type="hidden" name="rules_json" id="prtdft-update-rules-json" value="<?php echo esc_attr((string)($settings['rules_json'] ?? '[]')); ?>">
                        <input type="hidden" name="ai_summary" id="prtdft-update-ai-summary" value="<?php echo esc_attr((string)($settings['ai_summary'] ?? '')); ?>">
                        <input type="hidden" name="ai_warnings_json" id="prtdft-update-ai-warnings" value="<?php echo esc_attr((string)($settings['ai_warnings_json'] ?? '[]')); ?>">
                        <input type="hidden" name="ai_last_result_json" id="prtdft-update-ai-last-result" value="<?php echo esc_attr((string)($settings['ai_last_result_json'] ?? '')); ?>">
                    </form>

                    <h3>Esempi pronti</h3>
                    <div class="prtdft-example-wrap">
                        <?php foreach ($examples as $example) : ?><button type="button" class="button prtdft-example" data-value="<?php echo esc_attr($example); ?>"><?php echo esc_html($example); ?></button><?php endforeach; ?>
                    </div>
                </div>

                <div style="display:grid;gap:20px;min-width:0;">
                    <div class="prtdft-admin-card">
                        <h2 style="margin-top:0;">Stato account</h2>
                        <p><strong>Stato:</strong> <?php echo esc_html($connected ? 'Connesso' : 'Non connesso'); ?></p>
                        <p><strong>Ultima sincronizzazione:</strong> <?php echo esc_html($settings['last_sync_at'] ?? ''); ?></p>
                        <?php if (!empty($settings['feed_txt_url'])) : ?><p class="prtdft-admin-links"><strong>Feed TXT:</strong><br><a href="<?php echo esc_url($settings['feed_txt_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($settings['feed_txt_url']); ?></a></p><?php endif; ?>
                        <?php if (!empty($settings['feed_xml_url'])) : ?><p class="prtdft-admin-links"><strong>Feed XML:</strong><br><a href="<?php echo esc_url($settings['feed_xml_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($settings['feed_xml_url']); ?></a></p><?php endif; ?>
                        <?php if (!$billingActive) : ?><p class="description">Il feed verra aggiornato automaticamente quando confermi una nuova regola o rimuovi un filtro, dopo l'attivazione dell'account.</p><?php endif; ?>
                    </div>

                    <div class="prtdft-admin-card">
                        <h2 style="margin-top:0;">Impostazioni tecniche</h2>
                        <form method="post" action="options.php">
                            <?php settings_fields('prtdft_settings_group'); ?>
                            <table class="form-table" role="presentation" style="margin-top:0;">
                                <tr><th scope="row">utm_source</th><td><input name="prtdft_settings[utm_source]" type="text" class="regular-text" value="<?php echo esc_attr($settings['utm_source'] ?? 'Trovaprezzi'); ?>"></td></tr>
                            </table>
                            <input type="hidden" name="prtdft_settings[api_base_url]" value="<?php echo esc_attr($settings['api_base_url'] ?? PRTDFT_Plugin::CORRECT_API_BASE_URL); ?>">
                            <input type="hidden" name="prtdft_settings[shop_id]" value="<?php echo esc_attr($settings['shop_id'] ?? ''); ?>">
                            <input type="hidden" name="prtdft_settings[api_token]" value="<?php echo esc_attr($settings['api_token'] ?? ''); ?>">
                            <input type="hidden" name="prtdft_settings[feed_txt_url]" value="<?php echo esc_attr($settings['feed_txt_url'] ?? ''); ?>">
                            <input type="hidden" name="prtdft_settings[feed_xml_url]" value="<?php echo esc_attr($settings['feed_xml_url'] ?? ''); ?>">
                            <input type="hidden" name="prtdft_settings[connected]" value="<?php echo esc_attr($settings['connected'] ?? 'no'); ?>">
                            <input type="hidden" name="prtdft_settings[last_sync_at]" value="<?php echo esc_attr($settings['last_sync_at'] ?? ''); ?>">
                            <input type="hidden" name="prtdft_settings[config_prompt]" value="<?php echo esc_attr($prompt); ?>">
                            <input type="hidden" name="prtdft_settings[rules_json]" value="<?php echo esc_attr((string)($settings['rules_json'] ?? '[]')); ?>">
                            <input type="hidden" name="prtdft_settings[ai_summary]" value="<?php echo esc_attr((string)($settings['ai_summary'] ?? '')); ?>">
                            <input type="hidden" name="prtdft_settings[ai_warnings_json]" value="<?php echo esc_attr((string)($settings['ai_warnings_json'] ?? '[]')); ?>">
                            <input type="hidden" name="prtdft_settings[ai_last_result_json]" value="<?php echo esc_attr((string)($settings['ai_last_result_json'] ?? '')); ?>">
                            <?php submit_button('Salva impostazioni tecniche', 'secondary'); ?>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <div id="prtdft-ai-confirm-modal" class="prtdft-ai-modal-backdrop" aria-hidden="true">
            <div class="prtdft-ai-modal" role="dialog" aria-modal="true" aria-label="Filtro riconosciuto">
                <div id="prtdft-ai-confirm-summary"></div>
                <div class="prtdft-ai-modal-actions">
                    <button type="button" class="button" id="prtdft-ai-cancel">No, annulla</button>
                    <button type="button" class="button button-primary" id="prtdft-ai-confirm">Si, applica</button>
                </div>
            </div>
        </div>
        <?php
    }
}
