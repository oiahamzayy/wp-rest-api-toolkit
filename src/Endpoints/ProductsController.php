<?php

namespace WPRestApiToolkit\Endpoints;

defined( 'ABSPATH' ) || exit;

/**
 * Custom products endpoint with advanced filtering, cursor pagination, and field projection.
 *
 * Base route: /wprat/v2/products
 */
class ProductsController extends \WP_REST_Controller {

    protected $namespace = 'wprat/v2';
    protected $rest_base = 'products';

    public function register_routes(): void {
        register_rest_route( $this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ $this, 'get_items' ],
                'permission_callback' => '__return_true',
                'args'                => $this->get_collection_params(),
            ],
        ] );

        register_rest_route( $this->namespace, '/' . $this->rest_base . '/(?P<id>[\d]+)', [
            [
                'methods'             => \WP_REST_Server::READABLE,
                'callback'            => [ $this, 'get_item' ],
                'permission_callback' => '__return_true',
                'args'                => [
                    'id' => [
                        'validate_callback' => fn( $v ) => is_numeric( $v ),
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
            [
                'methods'             => \WP_REST_Server::EDITABLE,
                'callback'            => [ $this, 'update_item' ],
                'permission_callback' => [ $this, 'update_item_permissions_check' ],
            ],
        ] );
    }

    /**
     * @param \WP_REST_Request $request Full request data.
     * @return \WP_REST_Response|\WP_Error
     */
    public function get_items( $request ) {
        $args = [
            'post_type'      => 'product',
            'post_status'    => 'publish',
            'posts_per_page' => min( absint( $request->get_param( 'per_page' ) ?: 12 ), 100 ),
            'no_found_rows'  => false,
            'meta_query'     => [],
            'tax_query'      => [],
        ];

        // Cursor-based pagination.
        $after = $request->get_param( 'after' );
        if ( $after ) {
            $args['date_query'] = [
                [ 'after' => sanitize_text_field( $after ), 'inclusive' => false ],
            ];
        }

        // Category filter.
        $category = $request->get_param( 'category' );
        if ( $category ) {
            $args['tax_query'][] = [
                'taxonomy' => 'product_cat',
                'field'    => 'slug',
                'terms'    => sanitize_key( $category ),
            ];
        }

        // Price range filter.
        $min_price = $request->get_param( 'min_price' );
        $max_price = $request->get_param( 'max_price' );

        if ( $min_price || $max_price ) {
            $args['meta_query'][] = [
                'key'     => '_price',
                'value'   => array_filter( [ (float) $min_price ?: null, (float) $max_price ?: null ] ),
                'compare' => $min_price && $max_price ? 'BETWEEN' : ( $min_price ? '>=' : '<=' ),
                'type'    => 'NUMERIC',
            ];
        }

        // Search.
        $search = $request->get_param( 's' );
        if ( $search ) {
            $args['s'] = sanitize_text_field( $search );
        }

        $query    = new \WP_Query( $args );
        $products = array_map( fn( \WP_Post $p ) => $this->prepare_item_for_response(
            wc_get_product( $p ),
            $request
        ), $query->posts );

        $response = rest_ensure_response( array_values( array_filter( $products ) ) );
        $response->header( 'X-WP-Total', $query->found_posts );
        $response->header( 'X-WP-TotalPages', $query->max_num_pages );

        return $response;
    }

    /**
     * @param \WP_REST_Request $request Full request data.
     * @return \WP_REST_Response|\WP_Error
     */
    public function get_item( $request ) {
        $product = wc_get_product( $request->get_param( 'id' ) );

        if ( ! $product || 'publish' !== $product->get_status() ) {
            return new \WP_Error( 'product_not_found', __( 'Product not found.', 'wp-rest-api-toolkit' ), [ 'status' => 404 ] );
        }

        return rest_ensure_response( $this->prepare_item_for_response( $product, $request ) );
    }

    /**
     * @param \WP_REST_Request $request Full request data.
     * @return \WP_REST_Response|\WP_Error
     */
    public function update_item( $request ) {
        $product = wc_get_product( $request->get_param( 'id' ) );

        if ( ! $product ) {
            return new \WP_Error( 'product_not_found', __( 'Product not found.', 'wp-rest-api-toolkit' ), [ 'status' => 404 ] );
        }

        $allowed_fields = [ 'name', 'description', 'regular_price', 'sale_price', 'stock_quantity' ];

        foreach ( $allowed_fields as $field ) {
            $value = $request->get_param( $field );
            if ( null === $value ) {
                continue;
            }

            $setter = 'set_' . $field;
            if ( method_exists( $product, $setter ) ) {
                $product->$setter( sanitize_text_field( $value ) );
            }
        }

        $product->save();

        return rest_ensure_response( $this->prepare_item_for_response( $product, $request ) );
    }

    public function update_item_permissions_check( $request ): bool|\WP_Error {
        if ( ! current_user_can( 'edit_products' ) ) {
            return new \WP_Error( 'rest_forbidden', __( 'You cannot edit products.', 'wp-rest-api-toolkit' ), [ 'status' => 403 ] );
        }
        return true;
    }

    /**
     * Shape a WC_Product into the REST response schema.
     *
     * @param \WC_Product      $product  Product instance.
     * @param \WP_REST_Request $request  Request for field projection.
     * @return array<string,mixed>
     */
    public function prepare_item_for_response( $product, $request ): array {
        if ( ! $product instanceof \WC_Product ) {
            return [];
        }

        $fields = $request->get_param( 'fields' )
            ? explode( ',', $request->get_param( 'fields' ) )
            : null;

        $data = [
            'id'               => $product->get_id(),
            'name'             => $product->get_name(),
            'slug'             => $product->get_slug(),
            'permalink'        => get_permalink( $product->get_id() ),
            'type'             => $product->get_type(),
            'status'           => $product->get_status(),
            'description'      => wp_strip_all_tags( $product->get_description() ),
            'short_description' => wp_strip_all_tags( $product->get_short_description() ),
            'sku'              => $product->get_sku(),
            'price'            => wc_format_decimal( $product->get_price() ),
            'regular_price'    => wc_format_decimal( $product->get_regular_price() ),
            'sale_price'       => wc_format_decimal( $product->get_sale_price() ),
            'on_sale'          => $product->is_on_sale(),
            'stock_status'     => $product->get_stock_status(),
            'stock_quantity'   => $product->get_stock_quantity(),
            'image'            => wp_get_attachment_url( $product->get_image_id() ) ?: null,
            'categories'       => $this->get_product_categories( $product ),
        ];

        if ( $fields ) {
            $data = array_intersect_key( $data, array_flip( $fields ) );
        }

        return $data;
    }

    /**
     * @param \WC_Product $product Product.
     * @return array<int,array{id:int,name:string,slug:string}>
     */
    private function get_product_categories( \WC_Product $product ): array {
        $terms = get_the_terms( $product->get_id(), 'product_cat' );

        if ( ! $terms || is_wp_error( $terms ) ) {
            return [];
        }

        return array_map( fn( \WP_Term $t ) => [
            'id'   => $t->term_id,
            'name' => $t->name,
            'slug' => $t->slug,
        ], $terms );
    }

    public function get_collection_params(): array {
        return [
            'per_page'  => [ 'type' => 'integer', 'default' => 12, 'minimum' => 1, 'maximum' => 100 ],
            'after'     => [ 'type' => 'string', 'format' => 'date-time' ],
            'category'  => [ 'type' => 'string' ],
            'min_price' => [ 'type' => 'number' ],
            'max_price' => [ 'type' => 'number' ],
            's'         => [ 'type' => 'string' ],
            'fields'    => [ 'type' => 'string', 'description' => 'Comma-separated list of fields to return.' ],
        ];
    }
}
