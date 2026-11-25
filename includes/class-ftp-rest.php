<?php
if (!defined('ABSPATH')) { exit; }

class PRTDFT_REST
{
    public function __construct()
    {
        add_action('rest_api_init', [$this, 'register_routes']);
    }

    public function register_routes(): void
    {
        // Preserve the authenticated endpoint used by the existing hosted service and direct distribution.
        foreach (['prtdev-product-feed-trovaprezzi/v1', 'feed-trovaprezzi/v1'] as $namespace) {
            register_rest_route($namespace, '/products', [
                'methods' => 'GET',
                'callback' => [$this, 'products'],
                'permission_callback' => [$this, 'authorize'],
            ]);
        }
    }

    public function authorize(WP_REST_Request $request)
    {
        if (PRTDFT_Plugin::is_installation_locked()) {
            return new WP_Error('prtdft_installation_locked', 'Installazione bloccata per mismatch dominio.', ['status' => 403]);
        }

        $settings = get_option('prtdft_settings', []);
        $token = (string)$request->get_header('X-API-Token');
        $shopId = (string)$request->get_header('X-Shop-Id');

        if (($settings['connected'] ?? 'no') !== 'yes') {
            return new WP_Error('prtdft_not_connected', 'Negozio non collegato.', ['status' => 403]);
        }
        if ($token === '' || $shopId === '') {
            return new WP_Error('prtdft_missing_auth', 'Autenticazione mancante.', ['status' => 401]);
        }
        if ($token !== (string)($settings['api_token'] ?? '') || $shopId !== (string)($settings['shop_id'] ?? '')) {
            return new WP_Error('prtdft_invalid_auth', 'Autenticazione non valida.', ['status' => 401]);
        }
        return true;
    }

    public function products(WP_REST_Request $request): WP_REST_Response
    {
        $page = max(1, (int)$request->get_param('page'));
        $limit = max(1, min(250, (int)($request->get_param('limit') ?: 100)));

        $query = new WP_Query([
            'post_type' => 'product',
            'post_status' => 'publish',
            'posts_per_page' => $limit,
            'paged' => $page,
            'fields' => 'ids',
            'no_found_rows' => false,
        ]);

        $items = [];
        $settings = get_option('prtdft_settings', []);
        $utm = (string)($settings['utm_source'] ?? 'Trovaprezzi');
        $rules = PRTDFT_Rules::get_rules_from_settings($settings);
        $excluded = PRTDFT_Workspace_Stats::auto_excluded($rules);
        if ($excluded) $rules[] = ['type' => 'exclude_variant_ids', 'values' => $excluded];
        $noVariants = PRTDFT_Rules::has_no_variants($rules);

        foreach ($query->posts as $productId) {
            $product = wc_get_product((int)$productId);
            if (!$product instanceof WC_Product) {
                continue;
            }
            $items = array_merge($items, $this->product_to_payload_items($product, $utm, $rules, $noVariants));
        }

        return new WP_REST_Response([
            'success' => true,
            'page' => $page,
            'limit' => $limit,
            'has_more' => $page < (int)$query->max_num_pages,
            'products' => array_values($items),
        ], 200);
    }

    private function product_to_payload_items(WC_Product $product, string $utm_source, array $rules, bool $noVariants): array
    {
        if ($product->is_type('variable') && !$noVariants) {
            $items = [];
            $availableVariantCount = $this->count_available_child_variants($product);

            foreach ($product->get_children() as $variationId) {
                $variation = wc_get_product((int)$variationId);
                if (!$variation instanceof WC_Product_Variation) {
                    continue;
                }

                $item = $this->build_variant_item($product, $variation, $utm_source, $rules, $availableVariantCount);
                if ($item !== null) {
                    $items[] = $item;
                }
            }

            if ($this->has_rule_type($rules, 'group_by_color') || $this->has_rule_type($rules, 'group_by_size')) {
                $items = $this->group_variant_items($product, $items, $rules, $utm_source);
            }

            return $items;
        }

        $item = $this->build_product_item($product, $utm_source, $rules);
        return $item !== null ? [$item] : [];
    }

    private function build_product_item(WC_Product $product, string $utm_source, array $rules): ?array
    {
        if ($product->is_type('variable')) {
            return $this->build_parent_aggregate_item($product, $utm_source, $rules);
        }

        $productId = (int)$product->get_id();
        $context = $this->build_common_context($product, null, 0);

        $item = [
            'external_product_id' => $productId,
            'external_variant_id' => 0,
            'name' => $this->normalize_name($product->get_name()),
            'brand' => (string)$context['brand'],
            'description' => wp_strip_all_tags($product->get_description() ?: $product->get_short_description()),
            'original_price' => (string)$product->get_regular_price(),
            'price' => (string)$product->get_price(),
            'code' => $this->resolve_code($product, null),
            'link' => add_query_arg(['utm_source' => $utm_source], get_permalink($productId)),
            'stock' => $this->raw_stock_string($product),
            'categories' => (string)$context['primary_category_path'],
            'image' => $this->image_url($product),
            'shipping_cost' => $context['shipping_cost'],
            'codice_produttore' => (string)$context['manufacturer_code'],
            'ean_code' => $this->resolve_ean($product, null),
            'parent_id' => '',
            'size' => '',
            'color' => '',
            'material' => '',
            'image2' => $this->gallery_image($product, 0),
            'image3' => $this->gallery_image($product, 1),
            'gender' => (string)$context['gender'],
            'weight' => $this->weight_string($product),
            'tag' => implode(',', $context['tag_names']),
            'condition' => (string)$context['condition'],
            'minsan' => $this->resolve_minsan($product, null),
            'tipologia' => (string)$context['primary_category_name'],
            'category' => (string)$context['primary_category_path'],
            'ageGroup' => (string)$context['age_group'],
            'harmonizedSystemCode' => (string)$context['harmonized_system_code'],
            'inventoryManagement' => (string)$context['inventory_management'],
        ];

        return $this->finalize_item($item, $context, $rules);
    }

    private function has_rule_type(array $rules, string $type): bool
    {
        foreach ($rules as $rule) {
            if ((string)($rule['type'] ?? '') === $type && !empty($rule['value'])) {
                return true;
            }
        }

        return false;
    }

    private function group_variant_items(WC_Product $parent, array $items, array $rules, string $utm_source): array
    {
        if (empty($items)) {
            return [];
        }

        $groupByColor = $this->has_rule_type($rules, 'group_by_color');
        $groupBySize = $this->has_rule_type($rules, 'group_by_size');
        if (!$groupByColor && !$groupBySize) {
            return array_values($items);
        }

        $groups = [];
        foreach ($items as $item) {
            $keyParts = [];
            if (!$groupByColor) {
                $keyParts[] = strtolower(trim((string)($item['color'] ?? '')));
            }
            if (!$groupBySize) {
                $keyParts[] = strtolower(trim((string)($item['size'] ?? '')));
            }
            $key = implode('|', $keyParts);
            if ($key === '') {
                $key = 'all';
            }
            $groups[$key][] = $item;
        }

        $grouped = [];
        $baseLink = add_query_arg(['utm_source' => $utm_source], get_permalink((int)$parent->get_id()));
        foreach ($groups as $groupItems) {
            $first = $groupItems[0];
            $sizes = [];
            $colors = [];
            $materials = [];
            $minPrice = null;
            $minRegular = null;
            $totalStock = 0.0;
            $hasStock = false;

            foreach ($groupItems as $groupItem) {
                $sizes[] = trim((string)($groupItem['size'] ?? ''));
                $colors[] = trim((string)($groupItem['color'] ?? ''));
                $materials[] = trim((string)($groupItem['material'] ?? ''));

                $price = (float)($groupItem['price'] ?? 0);
                if ($price > 0 && ($minPrice === null || $price < $minPrice)) {
                    $minPrice = $price;
                }

                $regular = (float)($groupItem['original_price'] ?? 0);
                if ($regular > 0 && ($minRegular === null || $regular < $minRegular)) {
                    $minRegular = $regular;
                }

                $stockValue = trim((string)($groupItem['stock'] ?? ''));
                if ($stockValue !== '' && is_numeric($stockValue)) {
                    $totalStock += (float)$stockValue;
                    $hasStock = true;
                }
            }

            $first['external_variant_id'] = count($groupItems) > 1 ? 0 : (int)($first['external_variant_id'] ?? 0);
            $first['link'] = $baseLink;
            $first['size'] = $groupBySize ? implode(',', array_values(array_filter(array_unique($sizes)))) : (string)($first['size'] ?? '');
            $first['color'] = $groupByColor ? implode(',', array_values(array_filter(array_unique($colors)))) : (string)($first['color'] ?? '');
            $first['material'] = implode(',', array_values(array_filter(array_unique($materials))));
            $first['price'] = $minPrice !== null ? number_format($minPrice, 2, '.', '') : (string)($first['price'] ?? '');
            $first['original_price'] = $minRegular !== null ? number_format($minRegular, 2, '.', '') : (string)($first['original_price'] ?? '');
            $first['stock'] = $hasStock ? rtrim(rtrim(number_format($totalStock, 2, '.', ''), '0'), '.') : (string)($first['stock'] ?? '');
            $grouped[] = $first;
        }

        return array_values($grouped);
    }

    private function build_variant_item(WC_Product $parent, WC_Product_Variation $variation, string $utm_source, array $rules, int $availableVariantCount): ?array
    {
        $context = $this->build_common_context($parent, $variation, $availableVariantCount);
        $productId = (int)$parent->get_id();
        $variantId = (int)$variation->get_id();

        $item = [
            'external_product_id' => $productId,
            'external_variant_id' => $variantId,
            'name' => $this->normalize_name($parent->get_name()),
            'brand' => (string)$context['brand'],
            'description' => wp_strip_all_tags($parent->get_description() ?: $parent->get_short_description()),
            'original_price' => (string)$variation->get_regular_price(),
            'price' => (string)$variation->get_price(),
            'code' => $this->resolve_code($parent, $variation),
            'link' => add_query_arg(['variation_id' => $variantId, 'utm_source' => $utm_source], get_permalink($productId)),
            'stock' => $this->raw_stock_string($variation),
            'categories' => (string)$context['primary_category_path'],
            'image' => $this->image_url($variation, $parent),
            'shipping_cost' => $context['shipping_cost'],
            'codice_produttore' => (string)$context['manufacturer_code'],
            'ean_code' => $this->resolve_ean($parent, $variation),
            'parent_id' => (string)$context['parent_group_id'],
            'size' => (string)$context['size'],
            'color' => (string)$context['color'],
            'material' => (string)$context['material'],
            'image2' => $this->gallery_image($parent, 0),
            'image3' => $this->gallery_image($parent, 1),
            'gender' => (string)$context['gender'],
            'weight' => $this->weight_string($variation, $parent),
            'tag' => implode(',', $context['tag_names']),
            'condition' => (string)$context['condition'],
            'minsan' => $this->resolve_minsan($parent, $variation),
            'tipologia' => (string)$context['primary_category_name'],
            'category' => (string)$context['primary_category_path'],
            'ageGroup' => (string)$context['age_group'],
            'harmonizedSystemCode' => (string)$context['harmonized_system_code'],
            'inventoryManagement' => (string)$context['inventory_management'],
        ];

        return $this->finalize_item($item, $context, $rules);
    }

    private function build_parent_aggregate_item(WC_Product $parent, string $utm_source, array $rules): ?array
    {
        $children = [];
        foreach ($parent->get_children() as $variationId) {
            $variation = wc_get_product((int)$variationId);
            if ($variation instanceof WC_Product_Variation) {
                $children[] = $variation;
            }
        }

        $availableVariantCount = $this->count_available_child_variants($parent);
        $context = $this->build_common_context($parent, null, $availableVariantCount);

        $minPrice = null;
        $minRegular = null;
        $totalStock = 0.0;
        $sizes = [];
        $colors = [];
        $materials = [];

        foreach ($children as $variation) {
            $price = (float)$variation->get_price();
            if ($price > 0 && ($minPrice === null || $price < $minPrice)) {
                $minPrice = $price;
            }

            $regular = (float)$variation->get_regular_price();
            if ($regular > 0 && ($minRegular === null || $regular < $minRegular)) {
                $minRegular = $regular;
            }

            $rawStock = $this->raw_stock_string($variation);
            if ($rawStock !== '' && is_numeric($rawStock)) {
                $totalStock += (float)$rawStock;
            }

            $attrs = $this->extract_variant_attributes($variation);
            if ($attrs['size'] !== '') {
                $sizes[] = $attrs['size'];
            }
            if ($attrs['color'] !== '') {
                $colors[] = $attrs['color'];
            }
            if ($attrs['material'] !== '') {
                $materials[] = $attrs['material'];
            }
        }

        $item = [
            'external_product_id' => (int)$parent->get_id(),
            'external_variant_id' => 0,
            'name' => $this->normalize_name($parent->get_name()),
            'brand' => (string)$context['brand'],
            'description' => wp_strip_all_tags($parent->get_description() ?: $parent->get_short_description()),
            'original_price' => $minRegular !== null ? number_format($minRegular, 2, '.', '') : (string)$parent->get_regular_price(),
            'price' => $minPrice !== null ? number_format($minPrice, 2, '.', '') : (string)$parent->get_price(),
            'code' => $this->resolve_code($parent, null),
            'link' => add_query_arg(['utm_source' => $utm_source], get_permalink((int)$parent->get_id())),
            'stock' => $totalStock > 0 ? rtrim(rtrim(number_format($totalStock, 2, '.', ''), '0'), '.') : $this->raw_stock_string($parent),
            'categories' => (string)$context['primary_category_path'],
            'image' => $this->image_url($parent),
            'shipping_cost' => $context['shipping_cost'],
            'codice_produttore' => (string)$context['manufacturer_code'],
            'ean_code' => $this->resolve_ean($parent, null),
            'parent_id' => '',
            'size' => implode(',', array_values(array_unique($sizes))),
            'color' => implode(',', array_values(array_unique($colors))),
            'material' => implode(',', array_values(array_unique($materials))),
            'image2' => $this->gallery_image($parent, 0),
            'image3' => $this->gallery_image($parent, 1),
            'gender' => (string)$context['gender'],
            'weight' => $this->weight_string($parent),
            'tag' => implode(',', $context['tag_names']),
            'condition' => (string)$context['condition'],
            'minsan' => $this->resolve_minsan($parent, null),
            'tipologia' => (string)$context['primary_category_name'],
            'category' => (string)$context['primary_category_path'],
            'ageGroup' => (string)$context['age_group'],
            'harmonizedSystemCode' => (string)$context['harmonized_system_code'],
            'inventoryManagement' => (string)$context['inventory_management'],
        ];

        return $this->finalize_item($item, $context, $rules);
    }

    private function finalize_item(array $item, array $context, array $rules): ?array
    {
        $item = PRTDFT_Rules::apply($item, $context, $rules);
        if ($item === null) {
            return null;
        }

        return $this->validate_required_fields($item, $context);
    }

    private function validate_required_fields(array $item, array $context): ?array
    {
        $item['name'] = $this->normalize_name((string)($item['name'] ?? ''));
        $item['description'] = $this->normalize_description((string)($item['description'] ?? ''));
        $item['code'] = $this->normalize_code((string)($item['code'] ?? ''));
        $item['brand'] = trim((string)($item['brand'] ?? ''));
        $item['link'] = trim((string)($item['link'] ?? ''));
        $item['category'] = trim((string)($item['category'] ?? ''));
        $item['categories'] = trim((string)($item['categories'] ?? ''));
        $item['image'] = trim((string)($item['image'] ?? ''));
        $item['shipping_cost'] = $this->normalize_decimal_string((string)($item['shipping_cost'] ?? ''));
        $item['price'] = $this->normalize_decimal_string((string)($item['price'] ?? ''));
        $item['condition'] = trim((string)($item['condition'] ?? ''));
        $item['parent_id'] = trim((string)($item['parent_id'] ?? ''));

        $requiredFields = [
            'name',
            'brand',
            'description',
            'price',
            'code',
            'link',
            'category',
            'image',
            'shipping_cost',
        ];

        foreach ($requiredFields as $field) {
            if ((string)$item[$field] === '') {
                return null;
            }
        }

        if (!$this->is_valid_offer_url($item['link']) || !$this->is_valid_offer_url($item['image'])) {
            return null;
        }

        if (!$this->is_numeric_feed_value($item['price']) || !$this->is_numeric_feed_value($item['shipping_cost'])) {
            return null;
        }

        if ((int)($context['variant_id'] ?? 0) > 0 && $item['parent_id'] === '') {
            return null;
        }

        if ($item['condition'] === '' && (int)($context['variant_id'] ?? 0) > 0) {
            return null;
        }

        return $item;
    }

    private function build_common_context(WC_Product $parent, ?WC_Product_Variation $variation, int $availableVariantCount): array
    {
        $productId = (int)$parent->get_id();
        $variantId = $variation ? (int)$variation->get_id() : 0;
        $categoryTerms = wp_get_post_terms($productId, 'product_cat');
        $tagTerms = wp_get_post_terms($productId, 'product_tag');

        $categoryNames = [];
        $categoryIds = [];
        $categoryPaths = [];
        if (!is_wp_error($categoryTerms)) {
            foreach ($categoryTerms as $term) {
                $categoryNames[] = (string)$term->name;
                $categoryIds[] = (string)$term->term_id;
                $path = $this->category_term_path($term);
                if ($path !== '') {
                    $categoryPaths[] = $path;
                }
            }
        }
        $categoryPaths = array_values(array_unique(array_filter(array_map('trim', $categoryPaths))));

        $tagNames = [];
        if (!is_wp_error($tagTerms)) {
            foreach ($tagTerms as $term) {
                $tagNames[] = (string)$term->name;
            }
        }

        $attrs = $variation ? $this->extract_variant_attributes($variation, $parent) : $this->extract_product_attributes($parent);

        return [
            'product_id' => $productId,
            'variant_id' => $variantId,
            'sku' => $variation ? ((string)$variation->get_sku() !== '' ? (string)$variation->get_sku() : (string)$parent->get_sku()) : (string)$parent->get_sku(),
            'brand' => $this->detect_brand($parent, $variation),
            'gender' => $this->detect_gender($parent, $variation, $tagNames),
            'variant_title' => $variation ? wc_get_formatted_variation($variation, true, false, false) : '',
            'category_names' => $categoryNames,
            'category_paths' => $categoryPaths,
            'category_ids' => $categoryIds,
            'tag_names' => $tagNames,
            'primary_category_name' => $this->primary_category_name(!empty($categoryPaths) ? $categoryPaths : $categoryNames),
            'primary_category_path' => $this->primary_category_path($categoryPaths, $categoryNames),
            'available_variant_count' => $availableVariantCount,
            'managing_stock' => $variation ? $variation->managing_stock() : $parent->managing_stock(),
            'size' => $attrs['size'],
            'color' => $attrs['color'],
            'material' => $attrs['material'],
            'shipping_cost' => $this->resolve_shipping_cost($variation ?: $parent, $parent),
            'manufacturer_code' => $this->resolve_manufacturer_code($parent, $variation),
            'condition' => $this->detect_condition($parent, $variation, $tagNames),
            'age_group' => $this->detect_age_group($parent, $variation, $categoryNames, $tagNames),
            'harmonized_system_code' => $this->resolve_harmonized_system_code($parent, $variation),
            'inventory_management' => $variation ? ($variation->managing_stock() ? 'SHOPIFY' : 'NOT_MANAGED') : ($parent->managing_stock() ? 'SHOPIFY' : 'NOT_MANAGED'),
            'parent_group_id' => $this->resolve_parent_group_id($parent),
            'weight_unit' => 'kg',
        ];
    }

    private function extract_product_attributes(WC_Product $product): array
    {
        $attributes = $product->get_attributes();
        return [
            'size' => $this->find_attribute_value($attributes, ['size', 'taglia', 'pa_size', 'pa_taglia']),
            'color' => $this->find_attribute_value($attributes, ['color', 'colore', 'pa_color', 'pa_colore']),
            'material' => $this->find_attribute_value($attributes, ['material', 'materiale', 'pa_material', 'pa_materiale']),
        ];
    }

    private function extract_variant_attributes(WC_Product_Variation $variation, ?WC_Product $parent = null): array
    {
        $attrs = $variation->get_attributes();
        $mapped = [
            'size' => $this->find_attribute_value($attrs, ['attribute_pa_size', 'attribute_pa_taglia', 'attribute_size', 'attribute_taglia', 'pa_size', 'pa_taglia', 'size', 'taglia']),
            'color' => $this->find_attribute_value($attrs, ['attribute_pa_color', 'attribute_pa_colore', 'attribute_color', 'attribute_colore', 'pa_color', 'pa_colore', 'color', 'colore']),
            'material' => $this->find_attribute_value($attrs, ['attribute_pa_material', 'attribute_pa_materiale', 'attribute_material', 'attribute_materiale', 'pa_material', 'pa_materiale', 'material', 'materiale']),
        ];

        if ($parent instanceof WC_Product) {
            $parentAttrs = $this->extract_product_attributes($parent);
            foreach ($mapped as $k => $v) {
                if ($v === '' && $parentAttrs[$k] !== '') {
                    $mapped[$k] = $parentAttrs[$k];
                }
            }
        }

        return $mapped;
    }

    private function detect_brand(WC_Product $parent, ?WC_Product_Variation $variation = null): string
    {
        $productId = (int)$parent->get_id();
        foreach (['brand', '_brand', 'manufacturer', 'marca'] as $metaKey) {
            $value = trim((string)get_post_meta($productId, $metaKey, true));
            if ($value !== '') {
                return $value;
            }
        }

        $products = array_filter([$variation, $parent]);
        foreach ($products as $product) {
            $attrs = $product->get_attributes();
            foreach (['pa_brand', 'brand', 'pa_marca', 'marca'] as $key) {
                $value = $this->find_attribute_value($attrs, [$key, 'attribute_' . $key]);
                if ($value !== '') {
                    return $value;
                }
            }
        }

        foreach (['product_brand', 'pwb-brand', 'yith_product_brand'] as $taxonomy) {
            $terms = wp_get_post_terms($productId, $taxonomy);
            if (is_wp_error($terms) || empty($terms)) {
                continue;
            }

            foreach ($terms as $term) {
                $name = trim((string)($term->name ?? ''));
                if ($name !== '') {
                    return $name;
                }
            }
        }

        return '';
    }

    private static function prtdft_str_contains(string $haystack, string $needle): bool
    {
        return $needle === '' || strpos($haystack, $needle) !== false;
    }

    private function detect_gender(WC_Product $parent, ?WC_Product_Variation $variation = null, array $tagNames = []): string
    {
        foreach (['gender', '_gender', 'genere'] as $metaKey) {
            $value = trim((string)get_post_meta((int)$parent->get_id(), $metaKey, true));
            if ($value !== '') {
                return strtolower($value);
            }
        }

        $products = array_filter([$variation, $parent]);
        foreach ($products as $product) {
            $attrs = $product->get_attributes();
            $value = $this->find_attribute_value($attrs, ['pa_gender', 'pa_genere', 'gender', 'genere', 'attribute_pa_gender', 'attribute_pa_genere']);
            if ($value !== '') {
                return strtolower($value);
            }
        }

        $haystack = strtolower(implode(',', $tagNames));
        foreach (['uomo', 'donna', 'bambino', 'bambina', 'boy', 'girl', 'man', 'woman', 'unisex'] as $token) {
            if ($haystack !== '' && self::prtdft_str_contains($haystack, $token)) {
                return $token;
            }
        }

        return '';
    }

    private function resolve_code(WC_Product $parent, ?WC_Product_Variation $variation): string
    {
        $sku = $variation ? (string)$variation->get_sku() : '';
        if ($sku === '') {
            $sku = (string)$parent->get_sku();
        }
        if ($sku !== '') {
            return $sku;
        }
        return $variation ? (string)$variation->get_id() : (string)$parent->get_id();
    }

    private function resolve_ean(WC_Product $parent, ?WC_Product_Variation $variation): string
    {
        $targets = [];
        if ($variation) {
            $targets[] = (int)$variation->get_id();
        }
        $targets[] = (int)$parent->get_id();

        foreach ($targets as $id) {
            foreach (['_ean', 'ean', '_ean_code', 'ean_code', '_barcode', 'barcode', '_alg_ean', 'alg_ean', '_gtin', 'gtin', '_gtin_code', 'gtin_code', '_upc', 'upc', '_isbn', 'isbn', '_wc_gpf_gtin', 'wc_gpf_gtin'] as $metaKey) {
                $value = trim((string)get_post_meta($id, $metaKey, true));
                if ($value !== '') {
                    return $value;
                }
            }
        }
        return '';
    }

    private function image_url(WC_Product $product, ?WC_Product $fallback = null): string
    {
        $imageId = (int)$product->get_image_id();
        if ($imageId <= 0 && $fallback instanceof WC_Product) {
            $imageId = (int)$fallback->get_image_id();
        }
        return $imageId > 0 ? (string)wp_get_attachment_url($imageId) : '';
    }

    private function gallery_image(WC_Product $product, int $index): string
    {
        $ids = $product->get_gallery_image_ids();
        return !empty($ids[$index]) ? (string)wp_get_attachment_url((int)$ids[$index]) : '';
    }

    private function raw_stock_string(WC_Product $product): string
    {
        $qty = $product->get_stock_quantity();
        return $qty === null ? '' : (string)$qty;
    }

    private function weight_string(WC_Product $product, ?WC_Product $fallback = null): string
    {
        $weight = trim((string)$product->get_weight());
        if ($weight === '' && $fallback instanceof WC_Product) {
            $weight = trim((string)$fallback->get_weight());
        }
        return $weight;
    }

    private function count_available_child_variants(WC_Product $product): int
    {
        $count = 0;
        foreach ($product->get_children() as $variationId) {
            $variation = wc_get_product((int)$variationId);
            if (!$variation instanceof WC_Product_Variation) {
                continue;
            }

            if (!$variation->exists() || !$variation->is_purchasable()) {
                continue;
            }

            $qty = $variation->get_stock_quantity();
            if ($qty === null) {
                if ($variation->is_in_stock()) {
                    $count++;
                }
                continue;
            }

            if ((float)$qty > 0) {
                $count++;
            }
        }
        return $count;
    }

    private function primary_category_name(array $categoryNames): string
    {
        return !empty($categoryNames) ? trim((string)$categoryNames[0]) : '';
    }

    private function primary_category_path(array $categoryPaths, array $categoryNames): string
    {
        if (!empty($categoryPaths)) {
            return trim((string)$categoryPaths[0]);
        }

        return !empty($categoryNames) ? trim((string)$categoryNames[0]) : '';
    }

    private function normalize_name(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($value)));
        if ($value === '') {
            return '';
        }

        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, 255);
        }

        return substr($value, 0, 255);
    }

    private function normalize_description(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($value)));
        if ($value === '') {
            return '';
        }

        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, 255);
        }

        return substr($value, 0, 255);
    }

    private function normalize_code(string $value): string
    {
        $value = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags($value)));
        if ($value === '') {
            return '';
        }

        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, 50);
        }

        return substr($value, 0, 50);
    }

    private function normalize_decimal_string(string $value): string
    {
        $value = trim(str_replace(',', '.', $value));
        if ($value === '') {
            return '0';
        }

        return $value;
    }

    private function is_numeric_feed_value(string $value): bool
    {
        return $value !== '' && is_numeric($value);
    }

    private function is_valid_offer_url(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        return (bool)preg_match('#^https?://#i', $value);
    }

    private function category_term_path(WP_Term $term): string
    {
        $parts = [];
        $ancestorIds = array_reverse(get_ancestors((int)$term->term_id, 'product_cat'));
        foreach ($ancestorIds as $ancestorId) {
            $ancestor = get_term((int)$ancestorId, 'product_cat');
            if ($ancestor && !is_wp_error($ancestor)) {
                $parts[] = trim((string)$ancestor->name);
            }
        }

        $parts[] = trim((string)$term->name);
        $parts = array_values(array_filter($parts));
        return implode(' > ', $parts);
    }

    private function resolve_parent_group_id(WC_Product $parent): string
    {
        $code = trim((string)$this->resolve_code($parent, null));
        if ($code !== '') {
            return $code;
        }

        $sku = trim((string)$parent->get_sku());
        if ($sku !== '') {
            return $sku;
        }

        return (string)$parent->get_id();
    }

    private function resolve_minsan(WC_Product $parent, ?WC_Product_Variation $variation): string
    {
        $targets = [];
        if ($variation) {
            $targets[] = (int)$variation->get_id();
        }
        $targets[] = (int)$parent->get_id();

        foreach ($targets as $id) {
            foreach (['_minsan', 'minsan', 'custom.minsan', 'custom_minsan', '_sku_minsan', 'sku_minsan'] as $metaKey) {
                $value = trim((string)get_post_meta($id, $metaKey, true));
                if ($value !== '') {
                    return $value;
                }
            }
        }

        foreach (PRTDFT_Rules::get_rules_from_settings(get_option('prtdft_settings', [])) as $rule) {
            if (($rule['type'] ?? '') === 'minsan_source') return '';
        }
        return $this->resolve_ean($parent, $variation);
    }

    private function resolve_manufacturer_code(WC_Product $parent, ?WC_Product_Variation $variation): string
    {
        $targets = [];
        if ($variation) {
            $targets[] = (int)$variation->get_id();
        }
        $targets[] = (int)$parent->get_id();

        foreach ($targets as $id) {
            foreach (['_mpn', 'mpn', '_manufacturer_part_number', 'manufacturer_part_number', '_codice_produttore', 'codice_produttore'] as $metaKey) {
                $value = trim((string)get_post_meta($id, $metaKey, true));
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return '';
    }

    private function resolve_harmonized_system_code(WC_Product $parent, ?WC_Product_Variation $variation): string
    {
        $targets = [];
        if ($variation) {
            $targets[] = (int)$variation->get_id();
        }
        $targets[] = (int)$parent->get_id();

        foreach ($targets as $id) {
            foreach (['_hs_code', 'hs_code', '_harmonized_system_code', 'harmonized_system_code', '_taric', 'taric'] as $metaKey) {
                $value = trim((string)get_post_meta($id, $metaKey, true));
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return '';
    }

    private function detect_condition(WC_Product $parent, ?WC_Product_Variation $variation = null, array $tagNames = []): string
    {
        $targets = [];
        if ($variation) {
            $targets[] = (int)$variation->get_id();
        }
        $targets[] = (int)$parent->get_id();

        $map = [
            'refurbished' => ['refurbished', 'ricondizionat', 'recondition', 'reacondicionad', 'generaluberholt', 'generalüberholt'],
            'used' => ['used', 'usat', 'occas', 'gebraucht', 'usado', 'usagé'],
            'new' => ['new', 'nuov', 'neuf', 'nuevo', 'nieuw', 'neu'],
        ];

        foreach ($targets as $id) {
            foreach (['condition', '_condition', 'condizione', '_condizione', 'stato'] as $metaKey) {
                $raw = $this->normalize_token((string)get_post_meta($id, $metaKey, true));
                $resolved = $this->map_condition_value($raw, $map);
                if ($resolved !== '') {
                    return $resolved;
                }
            }
        }

        $products = array_filter([$variation, $parent]);
        foreach ($products as $product) {
            $attrs = $product->get_attributes();
            $raw = $this->normalize_token($this->find_attribute_value($attrs, ['condition', 'condizione', 'stato', 'attribute_condition', 'attribute_condizione']));
            $resolved = $this->map_condition_value($raw, $map);
            if ($resolved !== '') {
                return $resolved;
            }
        }

        $text = $this->normalize_token($parent->get_name() . ' ' . implode(',', $tagNames));
        $resolved = $this->map_condition_value($text, $map);
        return $resolved !== '' ? $resolved : 'new';
    }

    private function map_condition_value(string $value, array $map): string
    {
        if ($value === '') {
            return '';
        }

        foreach ($map as $canonical => $tokens) {
            if ($value === $canonical) {
                return $canonical;
            }
            foreach ($tokens as $token) {
                if (strpos($value, $token) !== false) {
                    return $canonical;
                }
            }
        }

        return '';
    }

    private function detect_age_group(WC_Product $parent, ?WC_Product_Variation $variation = null, array $categoryNames = [], array $tagNames = []): string
    {
        $targets = [];
        if ($variation) {
            $targets[] = (int)$variation->get_id();
        }
        $targets[] = (int)$parent->get_id();

        foreach ($targets as $id) {
            foreach (['age_group', '_age_group', 'agegroup', 'ageGroup', 'target_age_group'] as $metaKey) {
                $value = trim((string)get_post_meta($id, $metaKey, true));
                if ($value !== '') {
                    return $this->normalize_age_group($value);
                }
            }
        }

        $text = implode(' ', array_filter([
            $parent->get_name(),
            $parent->get_description(),
            implode(' ', $categoryNames),
            implode(' ', $tagNames),
        ]));

        $normalized = $this->normalize_token($text);
        if ($normalized === '') {
            return '';
        }

        if (preg_match('/\b(newborn|neonato|neonati)\b/u', $normalized)) {
            return 'newborn';
        }
        if (preg_match('/\b(infant|infantile|neonat|baby|bebe|beb[eè])\b/u', $normalized)) {
            return 'infant';
        }
        if (preg_match('/\b(toddler)\b/u', $normalized)) {
            return 'toddler';
        }
        if (preg_match('/\b(kids|kid|child|children|junior|ragazz|bambin|bimbo|bimba)\b/u', $normalized)) {
            return 'kids';
        }

        return '';
    }

    private function normalize_age_group(string $value): string
    {
        $value = $this->normalize_token($value);
        if ($value === '') {
            return '';
        }

        if (strpos($value, 'newborn') !== false || strpos($value, 'neonato') !== false) {
            return 'newborn';
        }
        if (strpos($value, 'infant') !== false || strpos($value, 'baby') !== false || strpos($value, 'bebe') !== false || strpos($value, 'beb') !== false) {
            return 'infant';
        }
        if (strpos($value, 'toddler') !== false) {
            return 'toddler';
        }
        if (strpos($value, 'kid') !== false || strpos($value, 'child') !== false || strpos($value, 'junior') !== false || strpos($value, 'bambin') !== false || strpos($value, 'ragazz') !== false || strpos($value, 'bimbo') !== false || strpos($value, 'bimba') !== false) {
            return 'kids';
        }
        if (strpos($value, 'adult') !== false || strpos($value, 'adulto') !== false) {
            return 'adult';
        }

        return trim($value);
    }

    private function resolve_shipping_cost(WC_Product $product, ?WC_Product $fallback = null): string
    {
        $targets = [(int)$product->get_id()];
        if ($fallback instanceof WC_Product && (int)$fallback->get_id() !== (int)$product->get_id()) {
            $targets[] = (int)$fallback->get_id();
        }

        foreach ($targets as $id) {
            foreach (['_shipping_cost', 'shipping_cost', '_custom_shipping_cost', 'custom_shipping_cost'] as $metaKey) {
                $value = trim((string)get_post_meta($id, $metaKey, true));
                if ($value !== '' && is_numeric(str_replace(',', '.', $value))) {
                    return number_format((float)str_replace(',', '.', $value), 2, '.', '');
                }
            }
        }

        if (method_exists($product, 'needs_shipping') && !$product->needs_shipping()) {
            return '0.00';
        }

        $calculated = $this->calculate_default_shipping_cost($product, $fallback);
        return $calculated !== null ? number_format($calculated, 2, '.', '') : '';
    }

    private function calculate_default_shipping_cost(WC_Product $product, ?WC_Product $fallback = null): ?float
    {
        if (!class_exists('WC_Shipping_Zones')) {
            return null;
        }

        $price = (float)$product->get_price();
        if ($price <= 0 && $fallback instanceof WC_Product) {
            $price = (float)$fallback->get_price();
        }

        $shippingClassId = method_exists($product, 'get_shipping_class_id') ? (int)$product->get_shipping_class_id() : 0;
        if ($shippingClassId <= 0 && $fallback instanceof WC_Product && method_exists($fallback, 'get_shipping_class_id')) {
            $shippingClassId = (int)$fallback->get_shipping_class_id();
        }

        $methods = [];
        foreach (WC_Shipping_Zones::get_zones() as $zoneData) {
            if (!empty($zoneData['shipping_methods']) && is_array($zoneData['shipping_methods'])) {
                $methods = array_merge($methods, $zoneData['shipping_methods']);
            }
        }

        $restOfWorld = new WC_Shipping_Zone(0);
        $restMethods = $restOfWorld->get_shipping_methods(true);
        if (is_array($restMethods)) {
            $methods = array_merge($methods, $restMethods);
        }

        $best = null;
        foreach ($methods as $method) {
            if (!is_object($method) || (($method->enabled ?? 'yes') !== 'yes')) {
                continue;
            }

            $methodId = (string)($method->id ?? '');
            if ($methodId === 'local_pickup') {
                continue;
            }

            if ($methodId === 'free_shipping') {
                $requires = (string)$method->get_option('requires', '');
                $minAmount = (float)$method->get_option('min_amount', 0);
                if ($requires === '' || $requires === 'none' || ($minAmount > 0 && $price >= $minAmount)) {
                    return 0.0;
                }
                continue;
            }

            if ($methodId !== 'flat_rate') {
                continue;
            }

            $cost = $this->flat_rate_cost($method, $price, $shippingClassId);
            if ($cost === null) {
                continue;
            }

            if ($best === null || $cost < $best) {
                $best = $cost;
            }
        }

        return $best;
    }

    private function flat_rate_cost($method, float $price, int $shippingClassId): ?float
    {
        $base = $this->evaluate_shipping_expression((string)$method->get_option('cost', ''), $price);
        if ($base === null) {
            $base = 0.0;
        }

        if ($shippingClassId <= 0) {
            return $base;
        }

        $classCost = $this->evaluate_shipping_expression((string)$method->get_option('class_cost_' . $shippingClassId, ''), $price);
        if ($classCost === null) {
            return $base;
        }

        $type = (string)$method->get_option('type', 'class');
        if ($type === 'order') {
            return $base + $classCost;
        }

        return $base + $classCost;
    }

    private function evaluate_shipping_expression(string $expression, float $price): ?float
    {
        $expression = trim($expression);
        if ($expression === '') {
            return null;
        }

        $expression = str_replace(['[cost]', '[qty]'], [number_format($price, 2, '.', ''), '1'], $expression);
        $expression = preg_replace('/\s+/', '', $expression) ?? $expression;

        if ($expression === '') {
            return null;
        }

        if (is_numeric($expression)) {
            return (float)$expression;
        }

        return null;
    }

    private function normalize_token(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (function_exists('mb_strtolower')) {
            $value = mb_strtolower($value, 'UTF-8');
        } else {
            $value = strtolower($value);
        }

        $value = strtr($value, ['à'=>'a','á'=>'a','è'=>'e','é'=>'e','ì'=>'i','í'=>'i','ò'=>'o','ó'=>'o','ù'=>'u','ú'=>'u']);
        return trim($value);
    }

    private function find_attribute_value($attributes, array $keys): string
    {
        if (!is_array($attributes)) {
            return '';
        }

        foreach ($keys as $key) {
            if (!isset($attributes[$key])) {
                continue;
            }

            $value = $attributes[$key];

            if (is_scalar($value)) {
                $value = trim((string)$value);
                if ($value !== '') {
                    return $this->humanize_attribute_value($value);
                }
            }

            if ($value instanceof WC_Product_Attribute) {
                $options = $value->get_options();
                if (empty($options)) {
                    continue;
                }

                if ($value->is_taxonomy()) {
                    $term = get_term((int)$options[0]);
                    if ($term && !is_wp_error($term)) {
                        return trim((string)$term->name);
                    }
                } else {
                    return trim((string)$options[0]);
                }
            }
        }

        return '';
    }

    private function humanize_attribute_value(string $value): string
    {
        $value = str_replace(['pa_', 'attribute_pa_', 'attribute_'], '', $value);
        $value = str_replace('-', ' ', $value);
        return trim($value);
    }
}
