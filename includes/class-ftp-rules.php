<?php
if (!defined('ABSPATH')) { exit; }

class PRTDFT_Rules
{
    public static function examples(): array
    {
        return [
            'Escludi i prodotti della categoria Bricolage',
            'Includi solo i prodotti della categoria Scarpe',
            'Includi solo i prodotti con tag outlet',
            'Includi solo i prodotti del brand Nike',
            'Includi solo le varianti 123,456',
            'Escludi le varianti 123,456',
            'Escludi i prodotti con stock zero',
            'Includi i prodotti con quantità 0',
            'Escludi i prodotti con quantità 0',
            'Se il magazzino non è gestito usa quantità 10',
            'Forza quantità positiva a 10',
            'Escludi i prodotti con quantità inferiore a 3',
            'Includi solo i prodotti tra 20 e 150 euro',
            'Usa categoria parziale',
            'Usa spedizione fissa 5,90',
            'Aumenta del 10% il prezzo',
            'Aumenta del 5% la spedizione',
            'Aggiungi il colore al titolo',
            'Aggiungi la taglia al titolo',
            'Aggiungi il titolo variante al titolo',
            'Aggiungi il peso al titolo',
            'Mostra il peso nel titolo in kg dividendo per 1000',
            'Usa il titolo come descrizione se la descrizione è vuota',
            'Pubblica solo il prodotto principale e non le varianti',
            'Escludi i prodotti che nel titolo contengono campionario',
            'Per la variante 123 usa titolo Promo Speciale',
            'Per la variante 123 usa categoria Scarpe Running',
            'Per la variante 123 dividi il prezzo per 10',
            'Usa lo SKU come codice interno',
            'Usa lo SKU come minsan',
            'Aggiungi il genere alla categoria',
            'Aggiungi il suffisso utm_source=Trovaprezzi',
            'Escludi i prodotti della categoria Stivali con meno di 3 varianti',
            'Prezzo minimo 20',
            'Prezzo massimo 150',
            'Raggruppa per colore',
            'Raggruppa per taglia',
            'Includi il campo peso nel feed',
        ];
    }

    public static function parse_prompt(string $prompt): array
    {
        $rules = [];
        $parts = preg_split('/[\r\n;]+/', $prompt) ?: [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $rule = self::parse_chunk($part);
            if ($rule !== null) {
                $rules[] = $rule;
            }
        }
        return self::dedupe_rules($rules);
    }

    private static function parse_chunk(string $chunk): ?array
    {
        $normalized = self::normalize($chunk);
        $subject = '(?:prodotti|prodotto|offerte|offerta|articoli|articolo|item)';

        if (preg_match('/^includi solo (?:i |le |gli )?' . $subject . ' della categoria (.+)$/u', $normalized, $m) ||
            preg_match('/^includi solo categoria[: ]+(.+)$/u', $normalized, $m)) {
            return ['type' => 'include_only_category', 'values' => self::split_values($m[1]), 'label' => 'Includi solo categoria'];
        }

        if (preg_match('/^escludi (?:i |le |gli )?' . $subject . ' della categoria (.+?) con meno di ([0-9]+) variant/i', $normalized, $m) ||
            preg_match('/^escludi categoria (.+?) con meno di ([0-9]+) variant/i', $normalized, $m)) {
            return [
                'type' => 'exclude_category_min_variants',
                'values' => self::split_values($m[1]),
                'min_variants' => (int)$m[2],
                'label' => 'Escludi categoria per soglia varianti'
            ];
        }

        if (preg_match('/^escludi (?:i |le |gli )?' . $subject . ' della categoria (.+)$/u', $normalized, $m) ||
            preg_match('/^escludi categoria[: ]+(.+)$/u', $normalized, $m)) {
            return ['type' => 'exclude_category', 'values' => self::split_values($m[1]), 'label' => 'Escludi categoria'];
        }

        if (preg_match('/^includi solo (?:i |le |gli )?' . $subject . ' con tag (.+)$/u', $normalized, $m) ||
            preg_match('/^includi solo tag[: ]+(.+)$/u', $normalized, $m)) {
            return ['type' => 'include_only_tag', 'values' => self::split_values($m[1]), 'label' => 'Includi solo tag'];
        }

        if (preg_match('/^escludi (?:i |le |gli )?' . $subject . ' con tag (.+)$/u', $normalized, $m) ||
            preg_match('/^escludi tag[: ]+(.+)$/u', $normalized, $m)) {
            return ['type' => 'exclude_tag', 'values' => self::split_values($m[1]), 'label' => 'Escludi tag'];
        }

        if (preg_match('/^includi solo (?:i |le |gli )?' . $subject . ' del brand (.+)$/u', $normalized, $m) ||
            preg_match('/^includi solo brand[: ]+(.+)$/u', $normalized, $m) ||
            preg_match('/^includi solo marchio[: ]+(.+)$/u', $normalized, $m)) {
            return ['type' => 'include_only_brand', 'values' => self::split_values($m[1]), 'label' => 'Includi solo brand'];
        }

        if (preg_match('/^escludi (?:i |le |gli )?' . $subject . ' del brand (.+)$/u', $normalized, $m) ||
            preg_match('/^escludi brand[: ]+(.+)$/u', $normalized, $m) ||
            preg_match('/^escludi marchio[: ]+(.+)$/u', $normalized, $m)) {
            return ['type' => 'exclude_brand', 'values' => self::split_values($m[1]), 'label' => 'Escludi brand'];
        }

        if (preg_match('/^includi solo (?:le )?varianti (.+)$/u', $normalized, $m) ||
            preg_match('/^includi varianti[: ]+(.+)$/u', $normalized, $m)) {
            return ['type' => 'include_only_variant_ids', 'values' => self::split_numeric_values($m[1]), 'label' => 'Includi solo varianti'];
        }

        if (preg_match('/^escludi (?:le )?varianti (.+)$/u', $normalized, $m) ||
            preg_match('/^escludi varianti[: ]+(.+)$/u', $normalized, $m)) {
            return ['type' => 'exclude_variant_ids', 'values' => self::split_numeric_values($m[1]), 'label' => 'Escludi varianti'];
        }

        if (preg_match('/^escludi genere[: ]+(.+)$/u', $normalized, $m)) {
            return ['type' => 'exclude_gender', 'values' => self::split_values($m[1]), 'label' => 'Escludi genere'];
        }

        if (preg_match('/^escludi .*titolo cont(?:iene|engono) (.+)$/u', $normalized, $m) ||
            preg_match('/^escludi parola[: ]+(.+)$/u', $normalized, $m)) {
            return ['type' => 'exclude_word', 'values' => self::split_values($m[1]), 'label' => 'Escludi parola'];
        }

        if (
            preg_match('/^(?:includi|mostra|mantieni)(?: anche)? .*quantita\s*(?:=|pari a)?\s*(0|zero)\b/u', $normalized) ||
            preg_match('/^(?:includi|mostra|mantieni)(?: anche)? .*stock\s*(?:=|pari a)?\s*(0|zero)\b/u', $normalized) ||
            preg_match('/^(?:includi|mostra|mantieni)(?: anche)? .*a\s*(0|zero)\b/u', $normalized)
        ) {
            return ['type' => 'disp0', 'value' => 1, 'label' => 'Includi quantità zero'];
        }

        if (
            preg_match('/^(?:escludi|rimuovi|non mostrare|scarta) .*quantita\s*(?:=|pari a)?\s*(0|zero)\b/u', $normalized) ||
            preg_match('/^(?:escludi|rimuovi|non mostrare|scarta) .*stock\s*(?:=|pari a)?\s*(0|zero)\b/u', $normalized) ||
            preg_match('/^(?:escludi|rimuovi|non mostrare|scarta) .*a\s*(0|zero)\b/u', $normalized)
        ) {
            return ['type' => 'disp0', 'value' => 2, 'label' => 'Escludi quantità zero'];
        }

        if (
            self::prtdft_str_contains($normalized, 'stock zero') ||
            self::prtdft_str_contains($normalized, 'quantita zero') ||
            self::prtdft_str_contains($normalized, 'quantita 0') ||
            self::prtdft_str_contains($normalized, 'offerte con quantita 0') ||
            self::prtdft_str_contains($normalized, 'offerte con quantita zero') ||
            self::prtdft_str_contains($normalized, 'esaurit')
        ) {
            return ['type' => 'exclude_out_of_stock', 'value' => true, 'label' => 'Escludi stock zero'];
        }

        if (preg_match('/quantita inferiore a ([0-9]+)/u', $normalized, $m) ||
            preg_match('/quantita minore di ([0-9]+)/u', $normalized, $m) ||
            preg_match('/quantita minima[: ]+([0-9]+)/u', $normalized, $m)) {
            return ['type' => 'min_quantity', 'value' => (int)$m[1], 'label' => 'Quantità minima'];
        }

        if (
            preg_match('/(?:magazzino non e gestito|inventario esterno).*(?:usa|imposta).*quantita\s+([0-9]+)/u', $normalized, $m) ||
            preg_match('/(?:usa|imposta).*quantita\s+([0-9]+).*(?:magazzino non e gestito|inventario esterno)/u', $normalized, $m)
        ) {
            return ['type' => 'qty_not_shopify', 'value' => (int)$m[1], 'label' => 'Magazzino esterno'];
        }

        if (self::prtdft_str_contains($normalized, 'magazzino non e gestito') || self::prtdft_str_contains($normalized, 'inventario esterno')) {
            return ['type' => 'qty_not_shopify', 'value' => 10, 'label' => 'Magazzino esterno'];
        }

        if (preg_match('/(?:quantita positiva|forza quantita).*?(?:a|di)?\s*([0-9]+)/u', $normalized, $m)) {
            return ['type' => 'qty_positive', 'value' => (int)$m[1], 'label' => 'Quantità positiva'];
        }

        if (self::prtdft_str_contains($normalized, 'quantita positiva') || self::prtdft_str_contains($normalized, 'forza quantita')) {
            return ['type' => 'qty_positive', 'value' => 10, 'label' => 'Quantità positiva'];
        }

        if (preg_match('/tra\s+([0-9]+(?:[\.,][0-9]+)?)\s+(?:e|ed)\s+([0-9]+(?:[\.,][0-9]+)?)/u', $normalized, $m) ||
            preg_match('/prezzo da\s+([0-9]+(?:[\.,][0-9]+)?)\s+a\s+([0-9]+(?:[\.,][0-9]+)?)/u', $normalized, $m)) {
            return [
                'type' => 'price_range',
                'min' => self::to_float($m[1]),
                'max' => self::to_float($m[2]),
                'label' => 'Intervallo prezzo'
            ];
        }

        if (preg_match('/prezzo minimo[: ]+([0-9]+(?:[\.,][0-9]+)?)/u', $normalized, $m) ||
            preg_match('/(?:includi|mostra).*(?:da|sopra) ([0-9]+(?:[\.,][0-9]+)?) euro/u', $normalized, $m)) {
            return [
                'type' => 'min_price_only',
                'min' => self::to_float($m[1]),
                'label' => 'Prezzo minimo'
            ];
        }

        if (preg_match('/prezzo massimo[: ]+([0-9]+(?:[\.,][0-9]+)?)/u', $normalized, $m) ||
            preg_match('/(?:includi|mostra).*(?:fino a|sotto) ([0-9]+(?:[\.,][0-9]+)?) euro/u', $normalized, $m)) {
            return [
                'type' => 'max_price_only',
                'max' => self::to_float($m[1]),
                'label' => 'Prezzo massimo'
            ];
        }

        if (self::prtdft_str_contains($normalized, 'categoria parziale')) {
            return ['type' => 'partial_category', 'value' => true, 'label' => 'Categoria parziale'];
        }

        if (self::prtdft_str_contains($normalized, 'raggruppa per colore')) {
            return ['type' => 'group_by_color', 'value' => true, 'label' => 'Raggruppa per colore'];
        }

        if (self::prtdft_str_contains($normalized, 'raggruppa per taglia') || self::prtdft_str_contains($normalized, 'raggruppa per misura')) {
            return ['type' => 'group_by_size', 'value' => true, 'label' => 'Raggruppa per taglia'];
        }

        if (self::prtdft_str_contains($normalized, 'campo peso nel feed') || self::prtdft_str_contains($normalized, 'includi il peso nel feed')) {
            return ['type' => 'include_weight_field_feed', 'value' => true, 'label' => 'Includi peso nel feed'];
        }

        if (self::prtdft_str_contains($normalized, 'prodotti piu cliccati e non venduti') || self::prtdft_str_contains($normalized, 'escludi in modo automatico i prodotti piu cliccati')) {
            return ['type' => 'auto_exclude_tpz', 'value' => true, 'label' => 'Auto esclusione prodotti piu cliccati'];
        }

        if (preg_match('/spedizione fissa\s+([0-9]+(?:[\.,][0-9]+)?)/u', $normalized, $m)) {
            return ['type' => 'shipping_fixed', 'value' => self::to_float($m[1]), 'label' => 'Spedizione fissa'];
        }

        if (preg_match('/aumenta del\s+([0-9]+(?:[\.,][0-9]+)?)%\s+il prezzo/u', $normalized, $m)) {
            return ['type' => 'add_perc_price', 'value' => self::to_float($m[1]), 'label' => 'Aumento % prezzo'];
        }

        if (preg_match('/aumenta del\s+([0-9]+(?:[\.,][0-9]+)?)%\s+la spedizione/u', $normalized, $m)) {
            return ['type' => 'add_perc_ship', 'value' => self::to_float($m[1]), 'label' => 'Aumento % spedizione'];
        }

        if (self::prtdft_str_contains($normalized, 'colore al titolo')) {
            return ['type' => 'include_color_in_title', 'value' => true, 'label' => 'Aggiungi colore al titolo'];
        }

        if (self::prtdft_str_contains($normalized, 'taglia al titolo')) {
            return ['type' => 'include_size_in_title', 'value' => true, 'label' => 'Aggiungi taglia al titolo'];
        }

        if (self::prtdft_str_contains($normalized, 'titolo variante al titolo')) {
            return ['type' => 'include_variant_title_in_title', 'value' => true, 'label' => 'Aggiungi titolo variante'];
        }

        if (self::prtdft_str_contains($normalized, 'peso al titolo')) {
            return ['type' => 'include_weight_in_title', 'value' => true, 'label' => 'Aggiungi peso al titolo'];
        }

        if (preg_match('/peso .* in ([a-z]+) .* dividendo per ([0-9]+(?:[\.,][0-9]+)?)/u', $normalized, $m)) {
            return [
                'type' => 'weight_title_format',
                'unit' => trim($m[1]),
                'divisor' => max(0.0001, self::to_float($m[2])),
                'label' => 'Formato peso nel titolo'
            ];
        }

        if (self::prtdft_str_contains($normalized, 'titolo come descrizione')) {
            return ['type' => 'title_in_description', 'value' => true, 'label' => 'Titolo come descrizione'];
        }

        if (self::prtdft_str_contains($normalized, 'non le varianti') || self::prtdft_str_contains($normalized, 'solo il prodotto principale') || self::prtdft_str_contains($normalized, 'senza varianti')) {
            return ['type' => 'no_variants', 'value' => true, 'label' => 'Solo prodotto principale'];
        }

        if (preg_match('/per la variante ([0-9]+) usa titolo (.+)$/u', $normalized, $m) ||
            preg_match('/titolo variante ([0-9]+)\s*=>\s*(.+)$/u', $normalized, $m)) {
            return ['type' => 'custom_variant_title', 'variant_id' => (int)$m[1], 'value' => trim($m[2]), 'label' => 'Titolo personalizzato'];
        }

        if (preg_match('/per la variante ([0-9]+) usa categoria (.+)$/u', $normalized, $m) ||
            preg_match('/categoria variante ([0-9]+)\s*=>\s*(.+)$/u', $normalized, $m)) {
            return ['type' => 'custom_variant_category', 'variant_id' => (int)$m[1], 'value' => trim($m[2]), 'label' => 'Categoria personalizzata'];
        }

        if (preg_match('/per la variante ([0-9]+) dividi il prezzo per ([0-9]+(?:[\.,][0-9]+)?)/u', $normalized, $m) ||
            preg_match('/prezzo per unita variante ([0-9]+)\s*=>\s*([0-9]+(?:[\.,][0-9]+)?)/u', $normalized, $m)) {
            return ['type' => 'price_per_unit', 'variant_id' => (int)$m[1], 'value' => max(0.0001, self::to_float($m[2])), 'label' => 'Prezzo per unità'];
        }

        if (self::prtdft_str_contains($normalized, 'sku come codice interno')) {
            return ['type' => 'code_interno_sku', 'value' => true, 'label' => 'SKU in codice interno'];
        }

        if (self::prtdft_str_contains($normalized, 'sku come minsan')) {
            return ['type' => 'minsan_sku', 'value' => true, 'label' => 'SKU in minsan'];
        }

        if (self::prtdft_str_contains($normalized, 'genere alla categoria')) {
            return ['type' => 'category_append_gender', 'value' => true, 'label' => 'Genere nella categoria'];
        }

        if (preg_match('/(?:suffisso|utm|parametri link)[: ]+(.+)$/u', $normalized, $m)) {
            return ['type' => 'suffix', 'value' => trim($m[1]), 'label' => 'Suffisso link'];
        }

        return null;
    }

    public static function get_rules_from_settings(array $settings): array
    {
        $rulesJson = (string)($settings['rules_json'] ?? '[]');
        $rules = json_decode($rulesJson, true);
        return is_array($rules) ? $rules : [];
    }

    public static function tracking_source(array $settings): string
    {
        $source = (string)($settings['utm_source'] ?? 'Trovaprezzi');
        foreach (self::get_rules_from_settings($settings) as $rule) {
            if (($rule['type'] ?? '') !== 'suffix') continue;
            $params = self::parse_suffix_params((string)($rule['value'] ?? ''));
            if (isset($params['utm_source']) && is_scalar($params['utm_source']) && (string)$params['utm_source'] !== '') $source = (string)$params['utm_source'];
        }
        return $source;
    }

    public static function has_no_variants(array $rules): bool
    {
        foreach ($rules as $rule) {
            if ((string)($rule['type'] ?? '') === 'no_variants' && !empty($rule['value'])) {
                return true;
            }
        }
        return false;
    }

    public static function apply(array $item, array $context, array $rules): ?array
    {
        if (empty($rules)) {
            return $item;
        }

        $item['stock'] = self::compute_effective_stock($item, $context, $rules);

        foreach ($rules as $rule) {
            $type = (string)($rule['type'] ?? '');

            if ($type === 'include_only_category' && !self::matches_any($context['category_names'] ?? [], $context['category_ids'] ?? [], $rule['values'] ?? [])) {
                return null;
            }

            if ($type === 'exclude_category' && self::matches_any($context['category_names'] ?? [], $context['category_ids'] ?? [], $rule['values'] ?? [])) {
                return null;
            }

            if ($type === 'exclude_category_min_variants'
                && self::matches_any($context['category_names'] ?? [], $context['category_ids'] ?? [], $rule['values'] ?? [])
                && (int)($context['available_variant_count'] ?? 0) < (int)($rule['min_variants'] ?? 0)) {
                return null;
            }

            if ($type === 'include_only_tag' && !self::matches_string_list($context['tag_names'] ?? [], $rule['values'] ?? [])) {
                return null;
            }

            if ($type === 'exclude_tag' && self::matches_string_list($context['tag_names'] ?? [], $rule['values'] ?? [])) {
                return null;
            }

            if ($type === 'include_only_brand' && !self::matches_scalar_values((string)($context['brand'] ?? ''), $rule['values'] ?? [])) {
                return null;
            }

            if ($type === 'exclude_brand' && self::matches_scalar_values((string)($context['brand'] ?? ''), $rule['values'] ?? [])) {
                return null;
            }

            if ($type === 'include_only_variant_ids') {
                $ruleIds = array_map('strval', $rule['values'] ?? []);
                $currentId = self::current_item_id($context);
                if ($currentId === '' || !in_array($currentId, $ruleIds, true)) {
                    return null;
                }
            }

            if ($type === 'exclude_variant_ids') {
                $ruleIds = array_map('strval', $rule['values'] ?? []);
                $currentId = self::current_item_id($context);
                if ($currentId !== '' && in_array($currentId, $ruleIds, true)) {
                    return null;
                }
            }

            if ($type === 'exclude_gender' && self::matches_scalar_values((string)($context['gender'] ?? ''), $rule['values'] ?? [])) {
                return null;
            }

            if ($type === 'exclude_word') {
                $haystack = self::normalize((string)($item['name'] ?? '') . ' ' . (string)($item['description'] ?? ''));
                foreach (($rule['values'] ?? []) as $value) {
                    if ($value !== '' && self::prtdft_str_contains($haystack, self::normalize((string)$value))) {
                        return null;
                    }
                }
            }

            if ($type === 'disp0') {
                $stock = trim((string)($item['stock'] ?? ''));
                $disp0 = (int)($rule['value'] ?? 1);
                if ($disp0 === 2 && ($stock === '' || (float)$stock <= 0)) {
                    return null;
                }
            }

            if ($type === 'exclude_out_of_stock') {
                $stock = trim((string)($item['stock'] ?? ''));
                if ($stock === '' || (float)$stock <= 0) {
                    return null;
                }
            }

            if ($type === 'min_quantity') {
                $stock = trim((string)($item['stock'] ?? ''));
                if ($stock === '' || (float)$stock < (float)($rule['value'] ?? 0)) {
                    return null;
                }
            }

            if ($type === 'exclude_no_image' && trim((string)($item['image'] ?? '')) === '') {
                return null;
            }

            if ($type === 'exclude_no_price') {
                $price = trim((string)($item['price'] ?? ''));
                if ($price === '' || (float)$price <= 0) {
                    return null;
                }
            }

            if ($type === 'price_range') {
                $price = (float)($item['price'] ?? 0);
                $min = (float)($rule['min'] ?? 0);
                $max = (float)($rule['max'] ?? 0);
                if ($price < $min || $price > $max) {
                    return null;
                }
            }

            if ($type === 'min_price_only') {
                $price = (float)($item['price'] ?? 0);
                $min = (float)($rule['min'] ?? 0);
                if ($price < $min) {
                    return null;
                }
            }

            if ($type === 'max_price_only') {
                $price = (float)($item['price'] ?? 0);
                $max = (float)($rule['max'] ?? 0);
                if ($max > 0 && $price > $max) {
                    return null;
                }
            }
        }

        foreach ($rules as $rule) {
            $type = (string)($rule['type'] ?? '');

            if ($type === 'partial_category') {
                $partial = trim((string)($context['primary_category_name'] ?? ''));
                if ($partial !== '') {
                    $item['categories'] = $partial;
                    $item['category'] = $partial;
                }
            }

            if ($type === 'custom_variant_title' && (int)($rule['variant_id'] ?? 0) === (int)self::current_item_id($context)) {
                $value = trim((string)($rule['value'] ?? ''));
                if ($value !== '') {
                    $item['name'] = $value;
                }
            }

            if ($type === 'price_per_unit' && (int)($rule['variant_id'] ?? 0) === (int)self::current_item_id($context)) {
                $divisor = max(0.0001, (float)($rule['value'] ?? 1));
                $item['price'] = self::divide_decimal_string((string)($item['price'] ?? ''), $divisor);
                if (trim((string)($item['original_price'] ?? '')) !== '') {
                    $item['original_price'] = self::divide_decimal_string((string)($item['original_price'] ?? ''), $divisor);
                }
            }

            if ($type === 'shipping_fixed') {
                $item['shipping_cost'] = self::format_decimal((float)($rule['value'] ?? 0));
            }


            if ($type === 'qty_positive') {
                $targetQty = (int)($rule['value'] ?? 10);
                if ($targetQty <= 0) {
                    $targetQty = 10;
                }
                $stock = trim((string)($item['stock'] ?? ''));
                if ($stock === '' || (float)$stock <= 0) {
                    $item['stock'] = (string)$targetQty;
                }
            }

            if ($type === 'add_perc_price') {
                $item['price'] = self::apply_percentage_string((string)($item['price'] ?? ''), (float)($rule['value'] ?? 0));
                if (trim((string)($item['original_price'] ?? '')) !== '') {
                    $item['original_price'] = self::apply_percentage_string((string)($item['original_price'] ?? ''), (float)($rule['value'] ?? 0));
                }
            }

            if ($type === 'add_perc_ship') {
                $item['shipping_cost'] = self::apply_percentage_string((string)($item['shipping_cost'] ?? ''), (float)($rule['value'] ?? 0));
            }

            if ($type === 'include_variant_title_in_title') {
                $item['name'] = self::append_piece((string)($item['name'] ?? ''), trim((string)($context['variant_title'] ?? '')));
            }

            if ($type === 'include_color_in_title') {
                $item['name'] = self::append_piece((string)($item['name'] ?? ''), trim((string)($item['color'] ?? '')));
            }

            if ($type === 'include_size_in_title') {
                $item['name'] = self::append_piece((string)($item['name'] ?? ''), trim((string)($item['size'] ?? '')));
            }

            if ($type === 'include_weight_in_title') {
                $weight = trim((string)($item['weight'] ?? ''));
                if ($weight !== '') {
                    $item['name'] = self::append_piece((string)($item['name'] ?? ''), $weight . ' ' . trim((string)($context['weight_unit'] ?? 'kg')));
                }
            }

            if ($type === 'weight_title_format') {
                $weightValue = trim((string)($item['weight'] ?? ''));
                if ($weightValue !== '' && is_numeric(str_replace(',', '.', $weightValue))) {
                    $divisor = max(0.0001, (float)($rule['divisor'] ?? 1));
                    $unit = trim((string)($rule['unit'] ?? 'kg'));
                    $calc = ((float)str_replace(',', '.', $weightValue)) / $divisor;
                    $item['weight'] = self::trim_decimal($calc);
                    $context['weight_unit'] = $unit;
                }
            }

            if ($type === 'title_in_description' && trim((string)($item['description'] ?? '')) === '') {
                $item['description'] = (string)($item['name'] ?? '');
            }

            if ($type === 'code_interno_sku') {
                $sku = trim((string)($context['sku'] ?? ''));
                if ($sku !== '') {
                    $item['code'] = $sku;
                }
            }

            if ($type === 'minsan_sku') {
                $sku = trim((string)($context['sku'] ?? ''));
                if ($sku !== '') {
                    $item['minsan'] = $sku;
                }
            }

            if ($type === 'category_append_gender') {
                $gender = trim((string)($context['gender'] ?? ''));
                if ($gender !== '') {
                    $base = trim((string)($item['categories'] ?? ''));
                    $item['categories'] = self::append_piece($base, $gender);
                    $item['category'] = self::append_piece((string)($item['category'] ?? ''), $gender);
                }
            }

            if ($type === 'custom_variant_category' && (int)($rule['variant_id'] ?? 0) === (int)self::current_item_id($context)) {
                $value = trim((string)($rule['value'] ?? ''));
                if ($value !== '') {
                    $item['categories'] = $value;
                    $item['category'] = $value;
                }
            }

            if ($type === 'minsan_source' && (string)($rule['value'] ?? '') === 'NULL') $item['minsan'] = '';

            if ($type === 'excluded_feed_categories') {
                $ignored = array_map([self::class, 'normalize'], (array)($rule['values'] ?? []));
                $parts = preg_split('/\s*(?:>|\||\/|;)+\s*/u', (string)($item['categories'] ?? '')) ?: [];
                $parts = array_values(array_filter($parts, static fn($value) => $value !== '' && !in_array(self::normalize($value), $ignored, true)));
                if (!$parts) return null;
                $item['categories'] = implode(' > ', $parts);
                $item['category'] = $item['categories'];
            }

            if ($type === 'suffix') {
                $item['link'] = self::merge_suffix_into_link(
                    (string)($item['link'] ?? ''),
                    trim((string)($rule['value'] ?? '')),
                    (int)($context['variant_id'] ?? 0)
                );
            }

            if ($type === 'include_weight_field_feed' && empty($rule['value'])) {
                $item['weight'] = '';
            }
        }

        if (trim((string)($item['category'] ?? '')) === '') {
            $item['category'] = (string)($item['categories'] ?? '');
        }

        return $item;
    }

    private static function compute_effective_stock(array $item, array $context, array $rules): string
    {
        $stock = trim((string)($item['stock'] ?? ''));
        $numericStock = $stock === '' ? 0.0 : (float)str_replace(',', '.', $stock);

        foreach ($rules as $rule) {
            $type = (string)($rule['type'] ?? '');

            if ($type === 'qty_not_shopify' && empty($context['managing_stock']) && $numericStock <= 0) {
                $targetQty = (int)($rule['value'] ?? 10);
                if ($targetQty <= 0) {
                    $targetQty = 10;
                }
                $numericStock = (float)$targetQty;
            }

            if ($type === 'qty_positive' && $numericStock <= 0) {
                $targetQty = (int)($rule['value'] ?? 10);
                if ($targetQty <= 0) {
                    $targetQty = 10;
                }
                $numericStock = (float)$targetQty;
            }
        }

        if ($stock === '' && $numericStock <= 0 && empty($context['managing_stock'])) {
            return '';
        }

        return self::trim_decimal($numericStock);
    }

    private static function current_item_id(array $context): string
    {
        $variantId = (int)($context['variant_id'] ?? 0);
        if ($variantId > 0) {
            return (string)$variantId;
        }
        $productId = (int)($context['product_id'] ?? 0);
        return $productId > 0 ? (string)$productId : '';
    }

    private static function split_values(string $value): array
    {
        $value = str_replace('*|*', ',', $value);
        $value = preg_replace('/\s+e\s+/u', ',', $value) ?? $value;
        $parts = array_map(static fn($v) => trim($v), explode(',', $value));
        $parts = array_values(array_filter($parts, static fn($v) => $v !== ''));
        return array_values(array_unique($parts));
    }

    private static function split_numeric_values(string $value): array
    {
        preg_match_all('/[0-9]+/', $value, $m);
        $values = array_map('intval', $m[0] ?? []);
        return array_values(array_unique(array_filter($values, static fn($v) => $v > 0)));
    }

    private static function dedupe_rules(array $rules): array
    {
        $seen = [];
        $out = [];
        foreach ($rules as $rule) {
            $key = md5(wp_json_encode($rule, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $rule;
        }
        return $out;
    }

    private static function prtdft_str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }

    private static function normalize(string $value): string
    {
        if (function_exists('mb_strtolower')) {
            $value = mb_strtolower($value, 'UTF-8');
        } else {
            $value = strtolower($value);
        }

        $map = ['à'=>'a','á'=>'a','è'=>'e','é'=>'e','ì'=>'i','í'=>'i','ò'=>'o','ó'=>'o','ù'=>'u','ú'=>'u'];
        $value = strtr($value, $map);
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    private static function clean_value(string $value): string
    {
        $value = trim($value, " \t\n\r\0\x0B'\"");
        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }

    private static function to_float(string $value): float
    {
        return (float)str_replace(',', '.', trim($value));
    }

    private static function matches_any(array $names, array $ids, array $needles): bool
    {
        foreach ($needles as $needle) {
            $needle = trim((string)$needle);
            if ($needle === '') {
                continue;
            }
            if (ctype_digit($needle) && in_array($needle, array_map('strval', $ids), true)) {
                return true;
            }
            if (self::matches_scalar_values(implode(',', $names), [$needle])) {
                return true;
            }
        }
        return false;
    }

    private static function matches_string_list(array $haystack, array $needles): bool
    {
        foreach ($haystack as $item) {
            if (self::matches_scalar_values((string)$item, $needles)) {
                return true;
            }
        }
        return false;
    }

    private static function matches_scalar_values(string $haystack, array $needles): bool
    {
        $haystackNorm = self::normalize($haystack);
        foreach ($needles as $needle) {
            $needleNorm = self::normalize((string)$needle);
            if ($needleNorm !== '' && self::prtdft_str_contains($haystackNorm, $needleNorm)) {
                return true;
            }
        }
        return false;
    }

    private static function append_piece(string $base, string $piece): string
    {
        $base = trim($base);
        $piece = trim($piece);
        if ($piece === '') {
            return $base;
        }
        if (self::matches_scalar_values($base, [$piece])) {
            return $base;
        }
        return $base === '' ? $piece : $base . ' ' . $piece;
    }

    private static function apply_percentage_string(string $value, float $percentage): string
    {
        $value = trim($value);
        if ($value === '') {
            return $value;
        }
        $number = (float)str_replace(',', '.', $value);
        if ($number <= 0) {
            return $value;
        }
        $number = $number + ($number * ($percentage / 100));
        return self::format_decimal($number);
    }

    private static function divide_decimal_string(string $value, float $divisor): string
    {
        $value = trim($value);
        if ($value === '') {
            return $value;
        }
        $number = (float)str_replace(',', '.', $value);
        if ($number <= 0 || $divisor <= 0) {
            return $value;
        }
        return self::format_decimal($number / $divisor);
    }

    private static function format_decimal(float $value): string
    {
        return number_format($value, 2, '.', '');
    }

    private static function trim_decimal(float $value): string
    {
        $formatted = number_format($value, 2, '.', '');
        return rtrim(rtrim($formatted, '0'), '.');
    }

    private static function parse_suffix_params(string $suffix): array
    {
        $suffix = trim($suffix);
        if ($suffix === '') {
            return [];
        }

        if (filter_var($suffix, FILTER_VALIDATE_URL) || preg_match('~^https?://~i', $suffix)) {
            $parts = wp_parse_url($suffix);
            if (!empty($parts['query'])) {
                parse_str($parts['query'], $params);
                return is_array($params) ? $params : [];
            }
            return ['utm_source' => $suffix];
        }

        $suffix = ltrim($suffix, "?& \t\n\r\0\x0B");
        if ($suffix !== '' && self::prtdft_str_contains($suffix, '=')) {
            parse_str($suffix, $params);
            if (is_array($params) && !empty($params)) {
                return $params;
            }
        }

        return ['utm_source' => $suffix];
    }

    private static function merge_suffix_into_link(string $link, string $suffix, int $variantId): string
    {
        $suffixParams = self::parse_suffix_params($suffix);
        if ($link === '') {
            return $link;
        }

        $parsed = wp_parse_url($link);
        if (!$parsed) {
            return $link;
        }

        $baseUrl =
            (isset($parsed['scheme']) ? $parsed['scheme'] . '://' : '') .
            ($parsed['host'] ?? '') .
            (isset($parsed['port']) ? ':' . $parsed['port'] : '') .
            ($parsed['path'] ?? '');

        $existing = [];
        if (!empty($parsed['query'])) {
            parse_str($parsed['query'], $existing);
        }

        $query = array_merge($existing, $suffixParams);
        if ($variantId > 0) {
            $query['variation_id'] = $variantId;
            $query['variant'] = $variantId;
        }

        foreach ($query as $k => $v) {
            if (is_array($v)) {
                unset($query[$k]);
                continue;
            }
            $query[$k] = trim((string)$v);
            if ($query[$k] === '') {
                unset($query[$k]);
            }
        }

        return $baseUrl . (!empty($query) ? '?' . http_build_query($query) : '');
    }
}
