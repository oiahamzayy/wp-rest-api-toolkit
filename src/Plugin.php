<?php

namespace WPRestApiToolkit;

defined( 'ABSPATH' ) || exit;

final class Plugin {

    private static ?Plugin $instance = null;

    private function __construct() {
        add_action( 'rest_api_init', [ $this, 'register_routes' ] );
        add_filter( 'rest_pre_dispatch', [ $this, 'enforce_rate_limit' ], 10, 3 );
        add_filter( 'rest_request_after_callbacks', [ $this, 'transform_response' ], 10, 3 );
    }

    public static function instance(): self {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function register_routes(): void {
        $controllers = [
            new Endpoints\ProductsController(),
            new Endpoints\AuthController(),
            new Endpoints\MediaController(),
        ];

        foreach ( $controllers as $controller ) {
            $controller->register_routes();
        }
    }

    /**
     * Rate limit enforcement before route callbacks execute.
     *
     * @param mixed            $result  Existing result or null.
     * @param \WP_REST_Server  $server  REST server instance.
     * @param \WP_REST_Request $request Incoming request.
     * @return mixed WP_Error on limit exceeded, otherwise pass through.
     */
    public function enforce_rate_limit( mixed $result, \WP_REST_Server $server, \WP_REST_Request $request ): mixed {
        if ( null !== $result ) {
            return $result;
        }

        $route = $request->get_route();

        // Only rate-limit our own namespace.
        if ( ! str_starts_with( $route, '/wprat/v2/' ) ) {
            return null;
        }

        $limiter = new RateLimit\Limiter();
        $key     = $limiter->key_for_request( $request );

        if ( $limiter->is_exceeded( $key ) ) {
            return new \WP_Error(
                'rate_limit_exceeded',
                __( 'Too many requests. Please slow down.', 'wp-rest-api-toolkit' ),
                [ 'status' => 429 ]
            );
        }

        $limiter->increment( $key );

        return null;
    }

    /**
     * Wrap all /wprat/ responses in a consistent envelope.
     *
     * @param \WP_REST_Response|\WP_Error $response Response from callbacks.
     * @param array                       $handler  Route handler array.
     * @param \WP_REST_Request            $request  Incoming request.
     */
    public function transform_response( mixed $response, array $handler, \WP_REST_Request $request ): mixed {
        if ( is_wp_error( $response ) ) {
            return $response;
        }

        if ( ! str_starts_with( $request->get_route(), '/wprat/v2/' ) ) {
            return $response;
        }

        $data = $response instanceof \WP_REST_Response ? $response->get_data() : $response;

        $envelope = [
            'success'   => true,
            'data'      => $data,
            'meta'      => [
                'version'   => WPRAT_VERSION,
                'timestamp' => gmdate( 'c' ),
            ],
        ];

        return rest_ensure_response( $envelope );
    }
}
