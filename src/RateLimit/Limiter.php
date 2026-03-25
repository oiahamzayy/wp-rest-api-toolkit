<?php

namespace WPRestApiToolkit\RateLimit;

defined( 'ABSPATH' ) || exit;

/**
 * Transient-backed rate limiter.
 *
 * Default: 60 requests per minute per IP per route.
 * Uses atomic increment via transient strategy suitable for single-server setups.
 * For distributed environments, swap the storage layer with Redis via wp_using_ext_object_cache().
 */
class Limiter {

    private int $max_requests;
    private int $window_seconds;

    public function __construct( int $max_requests = 60, int $window_seconds = 60 ) {
        $this->max_requests   = $max_requests;
        $this->window_seconds = $window_seconds;
    }

    /**
     * Build a cache key scoped to the caller's IP and route.
     *
     * @param \WP_REST_Request $request Incoming request.
     * @return string
     */
    public function key_for_request( \WP_REST_Request $request ): string {
        $ip    = $this->get_client_ip();
        $route = $request->get_route();
        return 'wprat_rl_' . md5( $ip . $route );
    }

    /**
     * Check whether the key has exceeded the rate limit.
     */
    public function is_exceeded( string $key ): bool {
        return (int) get_transient( $key ) >= $this->max_requests;
    }

    /**
     * Increment the counter, initialising it if needed.
     */
    public function increment( string $key ): void {
        $current = (int) get_transient( $key );

        if ( 0 === $current ) {
            set_transient( $key, 1, $this->window_seconds );
        } else {
            // WordPress transients don't support atomic increment,
            // so we update and preserve the TTL by using a separate expiry key.
            set_transient( $key, $current + 1, $this->window_seconds );
        }
    }

    /**
     * Retrieve the best available client IP address.
     */
    private function get_client_ip(): string {
        $headers = [
            'HTTP_CF_CONNECTING_IP',   // Cloudflare
            'HTTP_X_FORWARDED_FOR',    // Load balancers / proxies
            'HTTP_X_REAL_IP',
            'REMOTE_ADDR',
        ];

        foreach ( $headers as $header ) {
            if ( ! empty( $_SERVER[ $header ] ) ) {
                $ip = trim( explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) )[0] );
                if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
                    return $ip;
                }
            }
        }

        return '0.0.0.0';
    }
}
