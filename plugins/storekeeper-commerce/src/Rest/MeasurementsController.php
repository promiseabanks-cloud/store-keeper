<?php

declare(strict_types=1);

namespace StoreKeeper\Commerce\Rest;

use StoreKeeper\Commerce\Core\Brand;
use StoreKeeper\Commerce\Core\Capabilities;
use StoreKeeper\Commerce\Core\Exception\NotFound;
use StoreKeeper\Commerce\Core\Exception\StoreKeeperException;
use StoreKeeper\Commerce\Customers\CustomerService;
use StoreKeeper\Commerce\Fulfilment\Fulfilment;
use StoreKeeper\Commerce\Fulfilment\MeasurementService;

/**
 * Saved measurement profiles on a customer (D-045), for staff taking a
 * made-to-order or bespoke order over the phone or at a fitting.
 */
final class MeasurementsController
{
    public function __construct(
        private readonly MeasurementService $measurements,
        private readonly CustomerService $customers,
    ) {
    }

    public function register(): void
    {
        $namespace = Brand::REST_NAMESPACE;
        $base = '/customers/(?P<uuid>[0-9a-fA-F-]{36})/measurements';

        register_rest_route($namespace, $base, [
            [
                'methods' => 'GET',
                'callback' => [$this, 'index'],
                'permission_callback' => Api::requireCapability(Capabilities::MANAGE_CUSTOMERS),
            ],
            [
                'methods' => 'POST',
                'callback' => [$this, 'save'],
                'permission_callback' => Api::requireCapability(Capabilities::MANAGE_CUSTOMERS),
            ],
        ]);

        register_rest_route($namespace, $base . '/(?P<id>\d+)', [
            'methods' => 'DELETE',
            'callback' => [$this, 'delete'],
            'permission_callback' => Api::requireCapability(Capabilities::MANAGE_CUSTOMERS),
        ]);

        register_rest_route($namespace, '/measurement-fields', [
            'methods' => 'GET',
            'callback' => static fn (): \WP_REST_Response => new \WP_REST_Response(['data' => Fulfilment::MEASUREMENT_FIELDS], 200),
            'permission_callback' => Api::requireCapability(Capabilities::CREATE_ORDERS),
        ]);
    }

    public function index(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            return new \WP_REST_Response(['data' => $this->measurements->forCustomer($this->customerId($request))], 200);
        } catch (StoreKeeperException $error) {
            return ErrorMapper::toWpError($error);
        }
    }

    public function save(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        $body = $request->get_json_params();
        if (!is_array($body)) {
            return new \WP_Error('validation_failed', 'A JSON body is required.', ['status' => 422]);
        }

        try {
            $saved = $this->measurements->save($this->customerId($request), $body, Api::staffActor($request));

            return new \WP_REST_Response(['data' => $saved], empty($body['id']) ? 201 : 200);
        } catch (StoreKeeperException $error) {
            return ErrorMapper::toWpError($error);
        }
    }

    public function delete(\WP_REST_Request $request): \WP_REST_Response|\WP_Error
    {
        try {
            $this->measurements->delete($this->customerId($request), (int) $request['id'], Api::staffActor($request));

            return new \WP_REST_Response(null, 204);
        } catch (StoreKeeperException $error) {
            return ErrorMapper::toWpError($error);
        }
    }

    private function customerId(\WP_REST_Request $request): int
    {
        $customer = $this->customers->findByUuid((string) $request['uuid']);
        if ($customer === null) {
            throw new NotFound('customer', (string) $request['uuid']);
        }

        return (int) $customer['id'];
    }
}
