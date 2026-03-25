<?php

namespace WPRestApiToolkit\Endpoints;

defined( 'ABSPATH' ) || exit;

/**
 * JWT-style token authentication endpoint.
 *
 * Issues signed tokens using WordPress's AUTH_KEY as the secret.
 * For production, replace with a proper JWT library (e.g. firebase/php-jwt).
 *
 * Routes:
 *   POST /wprat/v2/auth/token     — issue token
 *   POST /wprat/v2/auth/refresh   — refresh token
 *   GET  /wprat/v2/auth/validate  — validate token
 */
class AuthController extends \WP_REST_Controller {

    protected $namespace = 'wprat/v2';
    protected $rest_base = 'auth';

    private const TOKEN_EXPIRY = 3600; // 1 hour

    public function register_routes(): void {
        register_rest_route( $this->namespace, '/' . $this->rest_base . '/token', [
            'methods'             => \WP_REST_Server::CREATABLE,
            'callback'            => [ $this, 'issue_token' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'username' => [
                    'required'          => true,
                    'type'              => 'string',
                    'sanitize_callback' => 'sanitize_user',
                ],
                'password' => [
                    'required' => true,
                    'type'     => 'string',
                ],
            ],
        ] );

        register_rest_route( $this->namespace, '/' . $this->rest_base . '/validate', [
            'methods'             => \WP_REST_Server::READABLE,
            'callback'            => [ $this, 'validate_token' ],
            'permission_callback' => [ $this, 'token_permission_check' ],
        ] );
    }

    /**
     * Issue a signed token for valid credentials.
     */
    public function issue_token( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
        $user = wp_authenticate(
            $request->get_param( 'username' ),
            $request->get_param( 'password' )
        );

        if ( is_wp_error( $user ) ) {
            return new \WP_Error(
                'invalid_credentials',
                __( 'Invalid username or password.', 'wp-rest-api-toolkit' ),
                [ 'status' => 401 ]
            );
        }

        $issued_at = time();
        $payload   = [
            'iss' => get_bloginfo( 'url' ),
            'iat' => $issued_at,
            'exp' => $issued_at + self::TOKEN_EXPIRY,
            'sub' => $user->ID,
        ];

        $token = $this->encode_token( $payload );

        return rest_ensure_response( [
            'token'      => $token,
            'expires_at' => gmdate( 'c', $payload['exp'] ),
            'user'       => [
                'id'    => $user->ID,
                'email' => $user->user_email,
                'name'  => $user->display_name,
                'roles' => $user->roles,
            ],
        ] );
    }

    /**
     * Return current user info for a valid token.
     */
    public function validate_token( \WP_REST_Request $request ): \WP_REST_Response {
        $user = wp_get_current_user();

        return rest_ensure_response( [
            'valid' => true,
            'user'  => [
                'id'    => $user->ID,
                'email' => $user->user_email,
                'name'  => $user->display_name,
                'roles' => $user->roles,
            ],
        ] );
    }

    /**
     * Validate the Bearer token from the Authorization header.
     */
    public function token_permission_check( \WP_REST_Request $request ): bool|\WP_Error {
        $auth_header = $request->get_header( 'Authorization' );

        if ( ! $auth_header || ! str_starts_with( $auth_header, 'Bearer ' ) ) {
            return new \WP_Error( 'missing_token', __( 'Authorization header missing.', 'wp-rest-api-toolkit' ), [ 'status' => 401 ] );
        }

        $token   = substr( $auth_header, 7 );
        $payload = $this->decode_token( $token );

        if ( ! $payload || $payload['exp'] < time() ) {
            return new \WP_Error( 'invalid_token', __( 'Token is invalid or expired.', 'wp-rest-api-toolkit' ), [ 'status' => 401 ] );
        }

        wp_set_current_user( $payload['sub'] );

        return true;
    }

    // -------------------------------------------------------------------------
    // Token encoding helpers (HMAC-SHA256)
    // -------------------------------------------------------------------------

    private function encode_token( array $payload ): string {
        $header    = $this->base64url_encode( wp_json_encode( [ 'alg' => 'HS256', 'typ' => 'JWT' ] ) );
        $body      = $this->base64url_encode( wp_json_encode( $payload ) );
        $signature = $this->base64url_encode( hash_hmac( 'sha256', "$header.$body", $this->get_secret(), true ) );

        return "$header.$body.$signature";
    }

    private function decode_token( string $token ): ?array {
        $parts = explode( '.', $token );

        if ( count( $parts ) !== 3 ) {
            return null;
        }

        [ $header, $body, $signature ] = $parts;

        $expected = $this->base64url_encode( hash_hmac( 'sha256', "$header.$body", $this->get_secret(), true ) );

        if ( ! hash_equals( $expected, $signature ) ) {
            return null;
        }

        $payload = json_decode( $this->base64url_decode( $body ), true );

        return is_array( $payload ) ? $payload : null;
    }

    private function get_secret(): string {
        return defined( 'WPRAT_JWT_SECRET' ) ? WPRAT_JWT_SECRET : wp_salt( 'auth' );
    }

    private function base64url_encode( string $data ): string {
        return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
    }

    private function base64url_decode( string $data ): string {
        return base64_decode( strtr( $data, '-_', '+/' ) . str_repeat( '=', 3 - ( 3 + strlen( $data ) ) % 4 ) );
    }
}
