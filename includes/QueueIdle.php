<?php
/** Shared by the PRT WooCommerce feed plugins. */
namespace PRT\FeedQueue;
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( __NAMESPACE__ . '\prt_feed_idle_delay' ) ) {
    /**
     * The normal delay protects the database when chaining batches. Keep it
     * even for jobs due during the delay, and whenever queue state is uncertain.
     */
    function prt_feed_idle_delay( $seconds, $runner = null ) {
        global $wpdb;
        if ( ! function_exists( 'wp_doing_ajax' ) || ! isset( $wpdb ) || ! empty( $wpdb->last_error )
            || 5 !== $seconds || ! wp_doing_ajax() || ! ( $runner instanceof \ActionScheduler_AsyncRequest_QueueRunner )
            || ! class_exists( '\\ActionScheduler', false ) || ! function_exists( 'as_get_datetime_object' ) ) {
            return $seconds;
        }
        try {
            $store = \ActionScheduler::store();
            if ( ! is_callable( [ $store, 'query_actions' ] ) ) {
                return $seconds;
            }
            $jobs = $store->query_actions( [
                'status'       => \ActionScheduler_Store::STATUS_PENDING,
                'date'         => as_get_datetime_object( time() + $seconds ),
                'date_compare' => '<=',
                'per_page'     => 1,
                'orderby'      => 'none',
            ] );
            if ( [] === $jobs && isset( $wpdb->last_error ) && '' === $wpdb->last_error ) {
                return 0;
            }
        } catch ( \Throwable $error ) {
            // Preserve the installed scheduler's delay on unavailable or incompatible stores.
        }
        return $seconds;
    }

    // Load once even when both feeds are active. Respect the standalone
    // filter during upgrades, regardless of the order in active_plugins.
    add_action( 'plugins_loaded', static function () {
        $filter = 'action_scheduler_async_request_sleep_seconds';
        if ( false === has_filter( $filter, 'PRT\QueueIdle\idle_delay' ) ) {
            add_filter( $filter, __NAMESPACE__ . '\prt_feed_idle_delay', 100, 2 );
        }
    }, 20 );
}
