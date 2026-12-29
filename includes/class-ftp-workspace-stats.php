<?php
if (!defined('ABSPATH')) { exit; }

final class PRTDFT_Workspace_Stats
{
    public function __construct()
    {
        add_action('woocommerce_checkout_create_order', [$this, 'attribute_order']);
        add_action('woocommerce_store_api_checkout_update_order_meta', [$this, 'attribute_order']);
    }

    public function attribute_order($order): void
    {
        $settings = get_option('prtdft_settings', []);
        if (($settings['connected'] ?? 'no') !== 'yes') return;
        $source = isset($_COOKIE['tpz_last_source']) ? sanitize_text_field(wp_unslash($_COOKIE['tpz_last_source'])) : '';
        if ($source !== '' && (strcasecmp($source, PRTDFT_Rules::tracking_source($settings)) === 0 || strcasecmp($source, (string)($settings['utm_source'] ?? 'Trovaprezzi')) === 0)) {
            $order->update_meta_data('_prtdft_attribution_source', $source);
        }
    }

    public static function range(string $from, string $to): array
    {
        $zone = new DateTimeZone('UTC');
        $today = new DateTimeImmutable('today', $zone);
        $parse = static function (string $value) use ($zone) {
            if ($value === '') return null;
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);
            if (!$date || $date->format('Y-m-d') !== $value) throw new InvalidArgumentException('Data non valida.');
            return $date;
        };
        $end = $parse($to) ?: $today;
        $start = $parse($from) ?: $end->sub(new DateInterval('P30D'));
        if ($start > $end) [$start, $end] = [$end, $start];
        if ($start->diff($end)->days > 365) $start = $end->sub(new DateInterval('P365D'));
        return [$start->format('Y-m-d'), $end->format('Y-m-d')];
    }

    public static function dashboard(string $from, string $to, bool $force = false): array
    {
        [$from, $to] = self::range($from, $to);
        $settings = get_option('prtdft_settings', []);
        $cache = 'prtdft_ws_stats_' . md5((string)($settings['shop_id'] ?? '') . $from . $to);
        if (!$force) {
            $cached = get_transient($cache);
            if (is_array($cached)) return $cached;
        }
        $response = PRTDFT_API::post('dashboard_rows.php', ['shop_id' => (string)($settings['shop_id'] ?? ''), 'from' => $from, 'to' => $to], true);
        if (empty($response['success']) || !isset($response['rows']) || !is_array($response['rows'])) throw new RuntimeException('Click non disponibili.');
        $orders = self::orders($from, $to, $settings);
        $data = self::aggregate($response['rows'], $orders, $from, $to);
        set_transient($cache, $data, 120);
        return $data;
    }

    private static function orders(string $from, string $to, array $settings): array
    {
        $orders = [];
        $page = 1;
        do {
            $batch = wc_get_orders(['type' => 'shop_order', 'status' => ['processing', 'completed', 'on-hold'],
                'date_created' => strtotime($from . ' 00:00:00 UTC') . '...' . strtotime($to . ' 23:59:59 UTC'),
                'limit' => 100, 'paged' => $page, 'paginate' => true, 'orderby' => 'ID', 'order' => 'ASC']);
            foreach ($batch->orders as $order) {
                $source = (string)$order->get_meta('_prtdft_attribution_source');
                if ($source === '') $source = (string)$order->get_meta('_wc_order_attribution_utm_source');
                $referrer = (string)$order->get_meta('_wc_order_attribution_referrer');
                $landing = (string)$order->get_meta('_wc_order_attribution_session_entry');
                $isTpz = self::is_tpz($source, $referrer, $landing, PRTDFT_Rules::tracking_source($settings))
                    || self::is_tpz($source, $referrer, $landing, (string)($settings['utm_source'] ?? 'Trovaprezzi'));
                $created = $order->get_date_created();
                if (!$created) continue;
                $row = ['id' => $order->get_id(), 'date' => gmdate('Y-m-d', $created->getTimestamp()),
                    'hour' => (int)gmdate('G', $created->getTimestamp()), 'is_tpz' => $isTpz, 'items' => []];
                foreach ($order->get_items('line_item') as $itemId => $item) {
                    $quantity = max(0, $item->get_quantity() + $order->get_qty_refunded_for_item($itemId));
                    $refundedTax = 0.0;
                    $taxes = $item->get_taxes();
                    foreach (array_keys($taxes['total'] ?? []) as $taxId) $refundedTax += abs((float)$order->get_tax_refunded_for_item($itemId, $taxId));
                    $revenue = max(0, (float)$item->get_total() + (float)$item->get_total_tax() - abs((float)$order->get_total_refunded_for_item($itemId)) - $refundedTax);
                    if ($quantity <= 0) continue;
                    $product = $item->get_product();
                    $row['items'][] = ['product_id' => (int)$item->get_product_id(), 'variant_id' => (int)$item->get_variation_id(),
                        'product_title' => $item->get_name(), 'variant_title' => '', 'qty' => $quantity, 'revenue' => $revenue,
                        'product_image' => $product ? (string)wp_get_attachment_image_url($product->get_image_id(), 'thumbnail') : ''];
                }
                if ($row['items']) $orders[] = $row;
            }
            $page++;
        } while ($page <= (int)$batch->max_num_pages);
        return $orders;
    }

    public static function is_tpz(string $source, string $referrer, string $landing, string $expected): bool
    {
        if ($source !== '' && (strcasecmp($source, $expected) === 0 || in_array(strtolower($source), ['trovaprezzi', 'drezzy'], true))) return true;
        $host = strtolower((string)wp_parse_url($referrer, PHP_URL_HOST));
        foreach (['trovaprezzi.it', 'drezzy.it'] as $domain) {
            if ($host === $domain || substr($host, -strlen('.' . $domain)) === '.' . $domain) return true;
        }
        $query = [];
        parse_str((string)wp_parse_url($landing, PHP_URL_QUERY), $query);
        return isset($query['utm_source']) && is_scalar($query['utm_source']) && strcasecmp((string)$query['utm_source'], $expected) === 0;
    }

    public static function aggregate(array $clickRows, array $orders, string $from, string $to, bool $includeAll = false): array
    {
        $summary = array_fill_keys(['clicks_tpz','sessions_tpz','orders_tpz','qty_tpz','revenue_tpz','orders_tot','qty_tot','revenue_tot'], 0);
        $days = [];
        $date = new DateTimeImmutable($from);
        $end = new DateTimeImmutable($to);
        while ($date <= $end) {
            $key = $date->format('Y-m-d');
            $days[$key] = ['date' => $key, 'clicks_tpz' => 0, 'orders_tpz' => 0, 'revenue_tpz' => 0, 'orders_tot' => 0, 'revenue_tot' => 0];
            $date = $date->add(new DateInterval('P1D'));
        }
        $matrix = array_fill(0, 7, array_fill(0, 24, ['clicks_tpz' => 0, 'orders_tpz' => 0]));
        $products = [];
        $ensure = static function (array $row) use (&$products): string {
            $key = (int)($row['product_id'] ?? 0) . ':' . (int)($row['variant_id'] ?? 0);
            if (!isset($products[$key])) {
                $products[$key] = ['product_id' => (int)($row['product_id'] ?? 0), 'variant_id' => (int)($row['variant_id'] ?? 0),
                    'product_title' => (string)($row['product_title'] ?? ''), 'variant_title' => (string)($row['variant_title'] ?? ''),
                    'product_image' => (string)($row['product_image'] ?? ''), 'clicks_tpz' => 0, 'sessions_tpz' => 0,
                    'orders_tpz' => 0, 'qty_tpz' => 0, 'revenue_tpz' => 0];
            }
            return $key;
        };
        foreach ($clickRows as $row) {
            $date = (string)($row['stat_date'] ?? '');
            if (!isset($days[$date])) continue;
            $hour = (int)($row['stat_hour'] ?? 0);
            if ($hour < 0 || $hour > 23) continue;
            $key = $ensure($row);
            $clicks = max(0, (int)($row['clicks_tpz'] ?? 0));
            $sessions = max(0, (int)($row['sessions_tpz'] ?? 0));
            $summary['clicks_tpz'] += $clicks;
            $summary['sessions_tpz'] += $sessions;
            $days[$date]['clicks_tpz'] += $clicks;
            $products[$key]['clicks_tpz'] += $clicks;
            $products[$key]['sessions_tpz'] += $sessions;
            $weekday = (int)(new DateTimeImmutable($date))->format('N') - 1;
            $matrix[$weekday][$hour]['clicks_tpz'] += $clicks;
        }
        $seenOrders = [];
        foreach ($orders as $order) {
            $date = (string)$order['date'];
            if (!isset($days[$date]) || isset($seenOrders[$order['id']])) continue;
            $seenOrders[$order['id']] = true;
            $isTpz = !empty($order['is_tpz']);
            $summary['orders_tot']++;
            $days[$date]['orders_tot']++;
            if ($isTpz) { $summary['orders_tpz']++; $days[$date]['orders_tpz']++; }
            $weekday = (int)(new DateTimeImmutable($date))->format('N') - 1;
            $hour = max(0, min(23, (int)$order['hour']));
            if ($isTpz) $matrix[$weekday][$hour]['orders_tpz']++;
            $orderProducts = [];
            foreach ($order['items'] as $item) {
                $quantity = max(0, (float)$item['qty']);
                $revenue = max(0, (float)$item['revenue']);
                $summary['qty_tot'] += $quantity;
                $summary['revenue_tot'] += $revenue;
                $days[$date]['revenue_tot'] += $revenue;
                if (!$isTpz) continue;
                $key = $ensure($item);
                $summary['qty_tpz'] += $quantity;
                $summary['revenue_tpz'] += $revenue;
                $days[$date]['revenue_tpz'] += $revenue;
                $products[$key]['qty_tpz'] += $quantity;
                $products[$key]['revenue_tpz'] += $revenue;
                if (!isset($orderProducts[$key])) { $products[$key]['orders_tpz']++; $orderProducts[$key] = true; }
            }
        }
        foreach ($products as &$product) {
            $product['cr'] = $product['clicks_tpz'] > 0 ? $product['orders_tpz'] / $product['clicks_tpz'] : 0;
            $product['conversion_rate'] = $product['cr'];
        }
        unset($product);
        $all = array_values($products);
        $sold = array_values(array_filter($all, static fn($p) => $p['orders_tpz'] > 0));
        $clicked = array_values(array_filter($all, static fn($p) => $p['clicks_tpz'] > 0));
        usort($sold, static fn($a, $b) => ($b['orders_tpz'] <=> $a['orders_tpz']) ?: ($b['revenue_tpz'] <=> $a['revenue_tpz']));
        usort($clicked, static fn($a, $b) => $b['clicks_tpz'] <=> $a['clicks_tpz']);
        $low = array_values(array_filter($clicked, static fn($p) => $p['clicks_tpz'] >= 5 && ($p['orders_tpz'] === 0 || $p['cr'] <= 0.10)));
        $summary['aov_tpz'] = $summary['orders_tpz'] ? $summary['revenue_tpz'] / $summary['orders_tpz'] : 0;
        $summary['aov_total'] = $summary['orders_tot'] ? $summary['revenue_tot'] / $summary['orders_tot'] : 0;
        $summary['cr_tpz'] = $summary['clicks_tpz'] ? $summary['orders_tpz'] / $summary['clicks_tpz'] : 0;
        $summary['products_sold_tpz'] = count($sold);
        $max = 0;
        foreach ($matrix as $row) foreach ($row as $cell) $max = max($max, $cell['clicks_tpz']);
        $result = ['success' => true, 'range' => ['from' => $from, 'to' => $to], 'summary' => $summary,
            'timeseries' => array_values($days), 'top_products_sold' => array_slice($sold, 0, 10),
            'top_products_clicked' => array_slice($clicked, 0, 30), 'low_conversion_products' => array_slice($low, 0, 20),
            'heatmap' => ['matrix' => $matrix, 'max_clicks' => $max]];
        if ($includeAll) $result['products'] = $all;
        return $result;
    }

    public static function auto_excluded(array $rules): array
    {
        $enabled = false;
        foreach ($rules as $rule) if (($rule['type'] ?? '') === 'auto_exclude_tpz' && !empty($rule['value'])) $enabled = true;
        if (!$enabled) return [];
        $now = time();
        $saved = get_option('prtdft_auto_excluded_items', []);
        $saved = is_array($saved) ? array_filter($saved, static fn($expires) => (int)$expires > time()) : [];
        if ((int)get_option('prtdft_auto_exclusion_checked_at', 0) < $now - DAY_IN_SECONDS) {
            try {
                $from = gmdate('Y-m-d', $now - 6 * DAY_IN_SECONDS);
                $to = gmdate('Y-m-d', $now);
                $settings = get_option('prtdft_settings', []);
                $response = PRTDFT_API::post('auto_exclusion_candidates.php', ['shop_id' => (string)($settings['shop_id'] ?? '')], true);
                if (empty($response['success']) || !isset($response['rows'])) throw new RuntimeException('Candidati non disponibili.');
                $rows = array_map(static function ($row) use ($to) { return $row + ['stat_date' => $to, 'stat_hour' => 0]; }, $response['rows']);
                $settings = get_option('prtdft_settings', []);
                $data = self::aggregate($rows, self::orders($from, $to, $settings), $from, $to, true);
                $candidates = array_filter($data['products'], static fn($item) => $item['clicks_tpz'] >= 20 && ($item['orders_tpz'] === 0 || $item['cr'] < 0.01));
                usort($candidates, static fn($a, $b) => $b['clicks_tpz'] <=> $a['clicks_tpz']);
                foreach (array_slice($candidates, 0, 10) as $item) {
                    $id = (int)($item['variant_id'] ?: $item['product_id']);
                    if ($id > 0) $saved[$id] = $now + 7 * DAY_IN_SECONDS;
                }
                update_option('prtdft_auto_exclusion_checked_at', $now, false);
                update_option('prtdft_auto_excluded_items', $saved, false);
            } catch (Throwable $e) { /* Keep unexpired exclusions when statistics are temporarily unavailable. */ }
        }
        return array_map('intval', array_keys($saved));
    }
}
