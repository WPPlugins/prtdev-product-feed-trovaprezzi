<?php
if (!defined('ABSPATH')) { exit; }

final class PRTDFT_Settings_Form
{
    public const FLAGS = [
        'auto_exclude_tpz' => 'auto_exclude_tpz', 'qty_positive' => 'qty_positive',
        'no_variants' => 'no_variants', 'gender_cat' => 'category_append_gender',
        'qty_not_shopify' => 'qty_not_shopify', 'cat_parz' => 'partial_category',
        'inc_color_title' => 'include_color_in_title', 'inc_size_title' => 'include_size_in_title',
        'inc_variant_title' => 'include_variant_title_in_title', 'inc_weight_title' => 'include_weight_in_title',
        'title_in_description' => 'title_in_description', 'group_color' => 'group_by_color',
        'group_size' => 'group_by_size',
    ];
    public const LISTS = [
        'only_cat' => 'include_only_category', 'only_tag' => 'include_only_tag',
        'only_brand' => 'include_only_brand', 'only_variant' => 'include_only_variant_ids',
        'escl_cat' => 'exclude_category', 'escl_tag' => 'exclude_tag',
        'escl_brand' => 'exclude_brand', 'exclude_variant' => 'exclude_variant_ids',
        'escl_word' => 'exclude_word', 'escl_gen' => 'exclude_gender',
    ];
    public const NUMBERS = [
        'qty' => 'min_quantity', 'ship_fixed' => 'shipping_fixed',
        'add_perc_price' => 'add_perc_price', 'add_perc_ship' => 'add_perc_ship',
    ];
    public const TABLES = [
        'price_per_unit' => 'price_per_unit', 'other_titles' => 'custom_variant_title',
        'other_categories' => 'custom_variant_category', 'escl_variants_cat' => 'exclude_category_min_variants',
    ];

    public static function defaults(): array
    {
        return array_fill_keys(array_keys(self::FLAGS), '0') + array_fill_keys(array_keys(self::LISTS), '') +
            ['disp0' => '1', 'qty' => '', 'ship_fixed' => '', 'suffix' => '', 'range_price' => '0',
             'min_price' => '', 'max_price_user' => '', 'price_per_unit' => '', 'escl_prod' => '',
             'escl_variants_cat' => '', 'other_titles' => '', 'other_categories' => '',
             'code_interno' => 'NULL', 'minsan' => 'metafield', 'add_perc_price' => '',
             'add_perc_ship' => '', 'type_weight' => 'kg', 'div_weight' => '1',
             'inc_weight_field_feed' => '1', 'excluded_feed_categories' => '', 'locale' => 'it'];
    }

    public static function values(array $rules): array
    {
        $v = self::defaults();
        foreach ($rules as $r) {
            $type = (string)($r['type'] ?? '');
            foreach (self::FLAGS as $field => $rule) if ($type === $rule) $v[$field] = empty($r['value']) ? '0' : '1';
            foreach (self::LISTS as $field => $rule) if ($type === $rule) {
                $v[$field] = implode($field === 'only_brand' || $field === 'escl_brand' ? '*|*' : ',', array_map('strval', $r['values'] ?? []));
            }
            foreach (self::NUMBERS as $field => $rule) if ($type === $rule) $v[$field] = (string)($r['value'] ?? '');
            if ($type === 'disp0') $v['disp0'] = (string)$r['value'];
            if ($type === 'exclude_out_of_stock') $v['disp0'] = '2';
            if ($type === 'suffix') $v['suffix'] = (string)($r['value'] ?? '');
            if ($type === 'code_interno_sku') $v['code_interno'] = 'sku';
            if ($type === 'minsan_sku') $v['minsan'] = 'sku';
            if ($type === 'minsan_source') $v['minsan'] = (string)($r['value'] ?? 'NULL');
            if ($type === 'include_weight_field_feed') $v['inc_weight_field_feed'] = empty($r['value']) ? '0' : '1';
            if ($type === 'weight_title_format') {
                $v['type_weight'] = (string)($r['unit'] ?? 'kg');
                $v['div_weight'] = (string)($r['divisor'] ?? 1);
            }
            if (in_array($type, ['price_range', 'min_price_only', 'max_price_only'], true)) {
                $v['range_price'] = '1';
                if (isset($r['min'])) $v['min_price'] = (string)$r['min'];
                if (isset($r['max'])) $v['max_price_user'] = (string)$r['max'];
            }
            if ($type === 'excluded_feed_categories') $v['excluded_feed_categories'] = implode("\n", $r['values'] ?? []);
            foreach (self::TABLES as $field => $rule) if ($type === $rule) {
                $id = $type === 'exclude_category_min_variants' ? implode(',', $r['values'] ?? []) : (string)($r['variant_id'] ?? 0);
                $value = $type === 'exclude_category_min_variants' ? (string)($r['min_variants'] ?? 1) : (string)($r['value'] ?? '');
                foreach (explode(',', $id) as $single) $v[$field] .= ($v[$field] === '' ? '' : '*|*') . $single . '=|>' . $value;
            }
        }
        $v['escl_prod'] = $v['exclude_variant'];
        return $v;
    }

    public static function list_values(string $value): array
    {
        $value = str_replace('*|*', ',', $value);
        return array_values(array_unique(array_filter(array_map('trim', explode(',', $value)), static fn($v) => $v !== '')));
    }

    public static function from_post(array $input, array $existing): array
    {
        $previousFlags = [];
        foreach ($existing as $r) if (in_array($r['type'] ?? '', ['qty_positive','qty_not_shopify'], true) && (int)($r['value'] ?? 0) > 0) $previousFlags[$r['type']] = (int)$r['value'];
        $fields = self::values($existing);
        $groups = [];
        foreach (self::FLAGS + self::LISTS + self::NUMBERS + self::TABLES as $field => $type) {
            $groups[$field] = [$type];
        }
        $prices = ['price_range', 'min_price_only', 'max_price_only'];
        $groups += [
            'disp0' => ['disp0', 'exclude_out_of_stock'], 'suffix' => ['suffix'],
            'range_price' => $prices, 'min_price' => $prices, 'max_price_user' => $prices,
            'code_interno' => ['code_interno_sku'], 'minsan' => ['minsan_sku', 'minsan_source'],
            'type_weight' => ['weight_title_format'], 'div_weight' => ['weight_title_format'],
            'inc_weight_field_feed' => ['include_weight_field_feed'],
            'excluded_feed_categories' => ['excluded_feed_categories'],
        ];
        $changed = [];
        foreach ($groups as $field => $types) {
            if (!isset($input[$field]) || !is_scalar($input[$field])) continue;
            $value = str_replace("\r\n", "\n", (string)$input[$field]);
            if (trim($value) === trim((string)$fields[$field])) continue;
            foreach ($types as $type) $changed[$type] = true;
        }
        if (!$changed) return $existing;
        $input += $fields;
        $rules = [];
        $text = static function (string $key) use ($input): string {
            return isset($input[$key]) && is_scalar($input[$key]) ? sanitize_text_field((string)$input[$key]) : '';
        };
        $number = static function (string $key, float $min = 0) use ($text): ?float {
            $value = str_replace(',', '.', $text($key));
            if ($value === '') return null;
            if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < $min) throw new InvalidArgumentException('Valore numerico non valido.');
            return (float)$value;
        };
        $add = static function (string $type, array $data) use (&$rules): void { $rules[] = ['type' => $type] + $data; };
        $add('disp0', ['value' => $text('disp0') === '2' ? 2 : 1]);
        $add('weight_title_format', ['unit' => $text('type_weight') ?: 'kg', 'divisor' => $number('div_weight', 1) ?? 1]);
        foreach (self::FLAGS as $field => $type) if ($text($field) === '1') $add($type, ['value' => in_array($field, ['qty_positive', 'qty_not_shopify'], true) ? ($previousFlags[$type] ?? 10) : true]);
        foreach (self::NUMBERS as $field => $type) {
            $value = $number($field);
            if ($value !== null) $add($type, ['value' => $field === 'qty' ? (int)$value : $value]);
        }
        foreach (self::LISTS as $field => $type) {
            $values = self::list_values($text($field));
            if (in_array($field, ['only_variant', 'exclude_variant'], true)) $values = array_values(array_filter(array_map('absint', $values)));
            if ($values) $add($type, ['values' => $values]);
        }
        if ($text('range_price') === '1') {
            $min = $number('min_price') ?? 0;
            $max = $number('max_price_user');
            if ($max !== null && $max < $min) throw new InvalidArgumentException('Il prezzo massimo deve essere maggiore o uguale al minimo.');
            $add($max === null ? 'min_price_only' : 'price_range', $max === null ? ['min' => $min] : ['min' => $min, 'max' => $max]);
        }
        foreach (self::TABLES as $field => $type) foreach (array_filter(explode('*|*', $text($field))) as $entry) {
            $parts = explode('=|>', $entry, 2);
            if (count($parts) !== 2 || trim($parts[0]) === '' || ($field !== 'escl_variants_cat' && (!ctype_digit($parts[0]) || (int)$parts[0] <= 0))) throw new InvalidArgumentException('Seleziona un prodotto o una collezione esistente.');
            [$id, $value] = $parts;
            if (in_array($field, ['price_per_unit', 'escl_variants_cat'], true) && (!is_numeric($value) || (float)$value < 1)) throw new InvalidArgumentException('Inserisci una soglia o un numero di unità valido.');
            $data = $field === 'escl_variants_cat' ? ['values' => [ctype_digit($id) ? (int)$id : $id], 'min_variants' => (int)$value] : ['variant_id' => (int)$id, 'value' => $field === 'price_per_unit' ? (float)$value : $value];
            $add($type, $data);
        }
        if ($text('suffix') !== '') $add('suffix', ['value' => $text('suffix')]);
        if ($text('code_interno') === 'sku') $add('code_interno_sku', ['value' => true]);
        if ($text('minsan') === 'sku') $add('minsan_sku', ['value' => true]);
        else $add('minsan_source', ['value' => $text('minsan') === 'metafield' ? 'metafield' : 'NULL']);
        $add('include_weight_field_feed', ['value' => $text('inc_weight_field_feed') === '1']);
        $excluded = isset($input['excluded_feed_categories']) && is_scalar($input['excluded_feed_categories']) ? sanitize_textarea_field((string)$input['excluded_feed_categories']) : '';
        $values = array_values(array_filter(array_map('trim', preg_split('/\R/u', $excluded) ?: [])));
        if ($values) $add('excluded_feed_categories', ['values' => array_values(array_unique($values))]);
        // Keep untouched rules in their original order, including metadata from earlier versions.
        $result = [];
        foreach ($existing as $rule) {
            if (!isset($changed[$rule['type'] ?? ''])) $result[] = $rule;
        }
        foreach ($rules as $rule) {
            if (isset($changed[$rule['type']])) $result[] = $rule;
        }
        return $result;
    }
}
