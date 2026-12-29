<?php
if (!defined('ABSPATH')) { exit; }

class PRTDFT_Tracker
{
    public function __construct()
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueue']);
    }

    public function enqueue(): void
    {
        if (is_admin() || !function_exists('is_product') || !is_product()) return;

        $settings = get_option('prtdft_settings', []);
        if (!is_array($settings)) return;
        if ((string)($settings['connected'] ?? 'no') !== 'yes') return;
        if ((string)($settings['shop_id'] ?? '') === '') return;
        if (!PRTDFT_Billing::can_configure()) return;

        $baseProductId = (int)get_queried_object_id();
        if ($baseProductId <= 0) return;

        $product = wc_get_product($baseProductId);
        if (!$product instanceof WC_Product) return;

        $variantId = 0;
        $variationIdParam = filter_input(INPUT_GET, 'variation_id', FILTER_DEFAULT, FILTER_REQUIRE_SCALAR);
        $variantParam = filter_input(INPUT_GET, 'variant', FILTER_DEFAULT, FILTER_REQUIRE_SCALAR);
        if (is_string($variationIdParam) && $variationIdParam !== '') {
            $variantId = absint(wp_unslash($variationIdParam));
        } elseif (is_string($variantParam) && $variantParam !== '') {
            $variantId = absint(wp_unslash($variantParam));
        }

        $variantTitle = '';
        if ($variantId > 0) {
            $variation = wc_get_product($variantId);
            if ($variation instanceof WC_Product_Variation) {
                $variantTitle = wc_get_formatted_variation($variation, true, false, false);
            }
        }

        $image = '';
        $imageId = (int)$product->get_image_id();
        if ($imageId > 0) $image = (string)wp_get_attachment_url($imageId);

        $collectionId = 0;
        $terms = wp_get_post_terms($baseProductId, 'product_cat');
        if (!is_wp_error($terms) && !empty($terms)) $collectionId = (int)$terms[0]->term_id;

        $handle = (string)get_post_field('post_name', $baseProductId);
        $title = wp_strip_all_tags((string)get_the_title($baseProductId));

        wp_enqueue_script('prtdev-product-feed-trovaprezzi-tracker', PRTDFT_PLUGIN_URL . 'assets/js/tracker.js', [], PRTDFT_PLUGIN_VERSION, true);
        wp_localize_script('prtdev-product-feed-trovaprezzi-tracker', 'PRTDFTTracker', [
            'endpoint' => trailingslashit($settings['api_base_url'] ?? PRTDFT_Plugin::CORRECT_API_BASE_URL) . 'click.php',
            'shopId' => (string)($settings['shop_id'] ?? ''),
            'utmSource' => PRTDFT_Rules::tracking_source($settings),
            'legacySource' => (string)($settings['utm_source'] ?? 'Trovaprezzi'),
            'productId' => $baseProductId,
            'variantId' => $variantId,
            'collectionId' => $collectionId,
            'brand' => '',
            'handle' => $handle,
            'title' => $title,
            'variantTitle' => $variantTitle,
            'image' => $image,
            'windowSeconds' => 1800,
        ]);
    }
}
