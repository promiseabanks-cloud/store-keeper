<?php

declare(strict_types=1);

namespace StoreKeeper\Commerce\Rest;

use StoreKeeper\Commerce\Core\Brand;
use StoreKeeper\Commerce\Core\Capabilities;
use StoreKeeper\Commerce\Core\Exception\StoreKeeperException;
use StoreKeeper\Commerce\Currency\CurrencyService;
use StoreKeeper\Commerce\Storefront\Cache;

/**
 * The currencies a shopper may pay in and their rates (D-046).
 */
final class CurrencyController
{
    public function __construct(private readonly CurrencyService $currencies)
    {
    }

    public function register(): void
    {
        $namespace = Brand::REST_NAMESPACE;

        register_rest_route($namespace, '/currencies', [
            'methods' => 'GET',
            'callback' => [$this, 'index'],
            'permission_callback' => Api::requireCapability(Capabilities::MANAGE_SETTINGS),
        ]);

        register_rest_route($namespace, '/currencies/(?P<code>[A-Za-z]{3})', [
            'methods' => 'PUT',
            'callback' => [$this, 'save'],
            'permission_callback' => Api::requireCapability(Capabilities::MANAGE_SETTINGS),
        ]);
    }

    public function index(): \WP_REST_Response
    {
        return new \WP_REST_Response([
            'data' => $this->currencies->all(),
            'supported' => CurrencyService::SUPPORTED,
            'rounding' => CurrencyService::ROUNDING,
        ], 200);
    }

    public function save(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $body = $request->get_json_params();
        if (!is_array($body)) {
            return new \WP_Error('validation_failed', 'A JSON body is required.', ['status' => 422]);
        }

        try {
            $saved = $this->currencies->save((string) $request['code'], $body, Api::staffActor($request));
            // Shop pages cache converted prices per currency.
            Cache::flush();

            return new \WP_REST_Response(['data' => $saved], 200);
        } catch (StoreKeeperException $error) {
            return ErrorMapper::toWpError($error);
        }
    }
}
