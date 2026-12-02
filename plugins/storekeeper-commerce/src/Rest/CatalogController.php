<?php

declare(strict_types=1);

namespace StoreKeeper\Commerce\Rest;

use StoreKeeper\Commerce\Catalog\CatalogRepository;
use StoreKeeper\Commerce\Catalog\CatalogService;
use StoreKeeper\Commerce\Core\Brand;
use StoreKeeper\Commerce\Core\Capabilities;
use StoreKeeper\Commerce\Core\Exception\StoreKeeperException;

/**
 * Catalog endpoints (§18). Controllers validate transport concerns, check the
 * capability, then delegate to the engine; they never contain business logic.
 */
final class CatalogController
{
    public function __construct(
        private readonly CatalogService $catalog,
        private readonly CatalogRepository $repository,
        private readonly Api $api,
    ) {
    }

    public function register(): void
    {
        $namespace = Brand::REST_NAMESPACE;

        register_rest_route($namespace, '/products', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'index'],
                'permission_callback' => Api::requireCapability(Capabilities::EDIT_PRODUCTS),
                'args' => [
                    'search' => ['type' => 'string', 'required' => false],
                    'limit' => ['type' => 'integer', 'required' => false, 'default' => 50],
                ],
            ],
            [
                'methods' => 'POST',
                'callback' => [$this, 'create'],
                'permission_callback' => Api::requireCapability(Capabilities::EDIT_PRODUCTS),
            ],
        ]);

        register_rest_route($namespace, '/variants', [
            'methods' => 'GET',
            'callback' => [$this, 'variants'],
            'permission_callback' => Api::requireCapability(Capabilities::CREATE_ORDERS),
            'args' => [
                'search' => ['type' => 'string', 'required' => false],
                'limit' => ['type' => 'integer', 'required' => false, 'default' => 100],
            ],
        ]);

        register_rest_route($namespace, '/products/(?P<uuid>[0-9a-fA-F-]{36})', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'show'],
                'permission_callback' => Api::requireCapability(Capabilities::EDIT_PRODUCTS),
            ],
        ]);

        // Photos by colour: the screen sends the whole state and gets it back.
        register_rest_route($namespace, '/products/(?P<uuid>[0-9a-fA-F-]{36})/photos', [
            [
                'methods' => 'GET',
                'callback' => [$this, 'photos'],
                'permission_callback' => Api::requireCapability(Capabilities::EDIT_PRODUCTS),
            ],
            [
                'methods' => 'PUT',
                'callback' => [$this, 'savePhotos'],
                'permission_callback' => Api::requireCapability(Capabilities::EDIT_PRODUCTS),
            ],
        ]);

        // D-045: stock, made to order or bespoke, with lead time and limits.
        register_rest_route($namespace, '/products/(?P<uuid>[0-9a-fA-F-]{36})/fulfilment', [
            'methods' => 'PUT',
            'callback' => [$this, 'fulfilment'],
            'permission_callback' => Api::requireCapability(Capabilities::EDIT_PRODUCTS),
        ]);
    }

    public function photos(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $product = $this->catalog->productByUuid((string) $request['uuid']);
        if ($product === null) {
            return new \WP_Error('not_found', 'Product not found.', ['status' => 404]);
        }

        try {
            return new \WP_REST_Response(['data' => $this->withUrls($this->catalog->colourPhotos((int) $product['id']))], 200);
        } catch (StoreKeeperException $error) {
            return ErrorMapper::toWpError($error);
        }
    }

    public function savePhotos(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $product = $this->catalog->productByUuid((string) $request['uuid']);
        if ($product === null) {
            return new \WP_Error('not_found', 'Product not found.', ['status' => 404]);
        }

        $body = $request->get_json_params();
        if (!is_array($body)) {
            return new \WP_Error('validation_failed', 'A JSON body is required.', ['status' => 422]);
        }

        try {
            $saved = $this->catalog->setColourPhotos(
                (int) $product['id'],
                is_array($body['groups'] ?? null) ? $body['groups'] : [],
                is_array($body['general'] ?? null) ? $body['general'] : [],
                Api::staffActor($request)
            );

            return new \WP_REST_Response(['data' => $this->withUrls($saved)], 200);
        } catch (StoreKeeperException $error) {
            return ErrorMapper::toWpError($error);
        }
    }

    /**
     * @param array<string,mixed> $state
     * @return array<string,mixed>
     */
    private function withUrls(array $state): array
    {
        $photo = static function (int $id): array {
            $thumb = function_exists('wp_get_attachment_image_url') ? wp_get_attachment_image_url($id, 'medium') : false;
            $full = function_exists('wp_get_attachment_url') ? wp_get_attachment_url($id) : false;

            $meta = function_exists('wp_get_attachment_metadata') ? wp_get_attachment_metadata($id) : false;
            $meta = is_array($meta) ? $meta : [];

            return [
                'id' => $id,
                'thumb' => (string) ($thumb ?: $full),
                'url' => (string) ($full ?: $thumb),
                'w' => (int) ($meta['width'] ?? 0),
                'h' => (int) ($meta['height'] ?? 0),
            ];
        };

        foreach ($state['groups'] as $index => $group) {
            $state['groups'][$index]['photos'] = array_map($photo, $group['photos']);
        }
        $state['general'] = array_map($photo, $state['general']);

        return $state;
    }

    public function fulfilment(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $product = $this->catalog->productByUuid((string) $request['uuid']);
        if ($product === null) {
            return new \WP_Error('not_found', 'Product not found.', ['status' => 404]);
        }

        $body = $request->get_json_params();
        if (!is_array($body)) {
            return new \WP_Error('validation_failed', 'A JSON body is required.', ['status' => 422]);
        }

        try {
            $updated = $this->catalog->setFulfilment((int) $product['id'], $body, Api::staffActor($request));

            return new \WP_REST_Response(['data' => $updated], 200);
        } catch (StoreKeeperException $error) {
            return ErrorMapper::toWpError($error);
        }
    }

    public function variants(\WP_REST_Request $request): \WP_REST_Response
    {
        return new \WP_REST_Response([
            'data' => $this->repository->variantsForPicker(
                $request->get_param('search'),
                min(200, max(1, (int) ($request->get_param('limit') ?: 100)))
            ),
        ], 200);
    }

    public function index(\WP_REST_Request $request): \WP_REST_Response
    {
        $products = $this->repository->listWithStock(
            $request->get_param('search'),
            min(200, max(1, (int) $request->get_param('limit')))
        );

        return new \WP_REST_Response(['data' => $products, 'next_cursor' => null], 200);
    }

    public function show(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $product = $this->catalog->productByUuid((string) $request['uuid']);
        if ($product === null) {
            return new \WP_Error('not_found', 'Product not found.', ['status' => 404]);
        }

        $variants = $this->catalog->variants((int) $product['id']);
        $media = [];

        return new \WP_REST_Response([
            'data' => [
                'product' => $product,
                'variants' => $variants,
                'media' => $media,
            ],
        ], 200);
    }

    public function create(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $body = $request->get_json_params();
        if (!is_array($body)) {
            return new \WP_Error('validation_failed', 'A JSON body is required.', ['status' => 422]);
        }

        try {
            $result = $this->api->idempotent(
                $request,
                'catalog.products.create',
                $body,
                fn (): array => $this->catalog->createProduct($body, Api::staffActor($request)),
                201
            );

            return new \WP_REST_Response($result->response, $result->statusCode, [
                'Idempotency-Replayed' => $result->replayed ? 'true' : 'false',
            ]);
        } catch (StoreKeeperException $error) {
            return ErrorMapper::toWpError($error);
        }
    }
}
