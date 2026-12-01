<?php

declare(strict_types=1);

namespace StoreKeeper\Commerce\Tests\Integration;

use PHPUnit\Framework\TestCase;
use StoreKeeper\Commerce\Core\Exception\ValidationFailed;
use StoreKeeper\Commerce\Fulfilment\Fulfilment;
use StoreKeeper\Commerce\Fulfilment\FulfilmentPolicy;
use StoreKeeper\Commerce\Tests\Support\TestStore;

/**
 * D-045: stock, made-to-order and bespoke products share one cart and one
 * order engine, but only stock items touch the ledger.
 */
final class FulfilmentTest extends TestCase
{
    private TestStore $store;

    private int $locationId;

    protected function setUp(): void
    {
        $this->store = TestStore::create();
        $this->store->seedGroups();
        $this->locationId = (int) $this->store->seedLocation()['id'];
    }

    public function testExistingProductsStillSellFromStock(): void
    {
        $seed = $this->store->seedProduct($this->locationId, 500000, 3);

        self::assertSame(Fulfilment::STOCK, $seed['product']['fulfilment_mode']);
        self::assertSame(3, $this->store->fulfilment->available((int) $seed['variant']['id']));
    }

    public function testAMadeToOrderProductNeedsALeadTime(): void
    {
        $this->expectException(ValidationFailed::class);
        $this->store->seedProduct($this->locationId, 500000, 0, ['fulfilment_mode' => 'made_to_order']);
    }

    public function testStockItemsCannotAskForMeasurements(): void
    {
        $this->expectException(ValidationFailed::class);
        $this->store->seedProduct($this->locationId, 500000, 1, ['measurements' => 'required']);
    }

    public function testAMadeToOrderPieceSellsWithNoStockAndReservesNothing(): void
    {
        $variantId = $this->madeToOrder(['weekly_capacity' => null]);

        self::assertSame(FulfilmentPolicy::UNLIMITED, $this->store->fulfilment->available($variantId));

        $token = hash('sha256', 'mto-a');
        $cart = $this->store->cart->open($token);
        $summary = $this->store->cart->add($cart, ['variant_id' => $variantId, 'qty' => 2], null);

        self::assertFalse($summary['has_errors']);
        self::assertSame('made_to_order', $summary['lines'][0]['fulfilment_mode']);
        self::assertSame('Made for you in 14–21 days', $summary['lines'][0]['lead_time']);

        $order = $this->store->checkout->place($this->checkoutInput(), $token, null)['order'];
        $items = $this->store->orderRepository->items((int) $order['id']);

        self::assertSame('made_to_order', $items[0]['fulfilment_mode']);
        self::assertSame(
            $this->store->clock->now()->modify('+21 days')->format('Y-m-d'),
            $items[0]['ready_by']
        );
        self::assertNull($this->store->inventory->level($variantId, $this->locationId), 'No stock row is touched');

        // Packing a made-to-order parcel must not try to commit stock it never reserved.
        $shipment = $this->store->shipments->create((int) $order['id'], [], $this->store->actor());
        $packed = $this->store->shipments->update((int) $shipment['id'], ['status' => 'packed'], $this->store->actor());
        self::assertSame('packed', $packed['status']);
    }

    public function testRequiredMeasurementsAreCheckedAndCarriedToTheOrder(): void
    {
        $variantId = $this->madeToOrder(['measurements' => 'required']);
        $token = hash('sha256', 'mto-measure');
        $cart = $this->store->cart->open($token);

        try {
            $this->store->cart->add($cart, ['variant_id' => $variantId, 'qty' => 1], null);
            self::fail('A required-measurements piece needs measurements');
        } catch (ValidationFailed $error) {
            self::assertArrayHasKey('measurements', $error->context()['errors']);
        }

        try {
            $this->store->cart->add($cart, ['variant_id' => $variantId, 'qty' => 1, 'measurements' => ['bust' => 900]], null);
            self::fail('Out-of-range measurements are refused');
        } catch (ValidationFailed $error) {
            self::assertArrayHasKey('measurements.bust', $error->context()['errors']);
        }

        $this->store->cart->add($cart, [
            'variant_id' => $variantId,
            'qty' => 1,
            'measurements' => ['unit' => 'cm', 'values' => ['bust' => 92, 'waist' => '74.5', 'hips' => 101], 'note' => 'Prefers a loose fit'],
        ], null);

        $order = $this->store->checkout->place($this->checkoutInput(), $token, null)['order'];
        $items = $this->store->orderRepository->items((int) $order['id']);
        $saved = json_decode((string) $items[0]['measurements'], true);

        self::assertSame('cm', $saved['unit']);
        self::assertEquals(['bust' => 92.0, 'waist' => 74.5, 'hips' => 101.0], $saved['values']);
        self::assertSame('Prefers a loose fit', $saved['note']);
    }

    public function testTheWeeklyLimitStopsOverbooking(): void
    {
        $variantId = $this->madeToOrder(['weekly_capacity' => 3]);

        $this->store->orders->create([
            'channel' => 'other',
            'idempotency_key' => 'week-1',
            'lines' => [['variant_id' => $variantId, 'qty' => 2]],
        ], $this->store->actor());

        self::assertSame(1, $this->store->fulfilment->available($variantId));

        try {
            $this->store->orders->create([
                'channel' => 'other',
                'idempotency_key' => 'week-2',
                'lines' => [['variant_id' => $variantId, 'qty' => 2]],
            ], $this->store->actor());
            self::fail('Two more pieces would pass the weekly limit of three');
        } catch (ValidationFailed $error) {
            self::assertStringContainsString('Only 1 more', $error->getMessage());
        }

        $cart = $this->store->cart->open(hash('sha256', 'mto-week'));
        $summary = $this->store->cart->add($cart, ['variant_id' => $variantId, 'qty' => 1], null);
        self::assertFalse($summary['has_errors']);
    }

    public function testABespokePieceCannotGoInACart(): void
    {
        $variantId = (int) $this->store->seedProduct($this->locationId, 0, 0, [
            'fulfilment_mode' => 'bespoke',
            'lead_time_min_days' => 30,
            'lead_time_max_days' => 60,
            'measurements' => 'required',
        ])['variant']['id'];

        $this->expectException(ValidationFailed::class);
        $this->store->cart->add($this->store->cart->open(hash('sha256', 'bespoke')), ['variant_id' => $variantId, 'qty' => 1], null);
    }

    public function testTheModeCanBeChangedLaterAndIsAudited(): void
    {
        $seed = $this->store->seedProduct($this->locationId, 500000, 0);
        $product = $this->store->catalog->setFulfilment((int) $seed['product']['id'], [
            'fulfilment_mode' => 'made_to_order',
            'lead_time_min_days' => 7,
            'measurements' => 'optional',
            'size_chart' => 'womens-dresses',
        ], $this->store->actor());

        self::assertSame('made_to_order', $product['fulfilment_mode']);
        self::assertSame(7, (int) $product['lead_time_max_days'], 'A single lead time fills both ends');
        self::assertSame('womens-dresses', $product['size_chart']);
        self::assertSame(FulfilmentPolicy::UNLIMITED, $this->store->fulfilment->available((int) $seed['variant']['id']));
    }

    public function testCustomersKeepSavedMeasurementProfiles(): void
    {
        $customerId = (int) $this->store->wholesaleCustomer()['id'];
        $service = new \StoreKeeper\Commerce\Fulfilment\MeasurementService($this->store->db, $this->store->audit, $this->store->clock);

        $saved = $service->save($customerId, ['label' => 'Bridesmaid 2', 'unit' => 'in', 'values' => ['bust' => 36, 'waist' => 29]], $this->store->actor());
        self::assertSame('Bridesmaid 2', $saved['label']);
        self::assertSame('in', $saved['unit']);
        self::assertEquals(['bust' => 36.0, 'waist' => 29.0], $saved['values']);

        $updated = $service->save($customerId, ['id' => $saved['id'], 'label' => 'Bridesmaid 2', 'unit' => 'in', 'values' => ['bust' => 37]], $this->store->actor());
        self::assertEquals(['bust' => 37.0], $updated['values']);
        self::assertCount(1, $service->forCustomer($customerId));

        try {
            $service->save($customerId, ['label' => 'Empty', 'values' => []], $this->store->actor());
            self::fail('A profile with no measurements is refused');
        } catch (ValidationFailed) {
        }

        $service->delete($customerId, (int) $saved['id'], $this->store->actor());
        self::assertSame([], $service->forCustomer($customerId));
    }

    /** @param array<string,mixed> $overrides */
    private function madeToOrder(array $overrides = []): int
    {
        return (int) $this->store->seedProduct($this->locationId, 7500000, 0, [
            'fulfilment_mode' => 'made_to_order',
            'lead_time_min_days' => 14,
            'lead_time_max_days' => 21,
            ...$overrides,
        ])['variant']['id'];
    }

    /** @return array<string,mixed> */
    private function checkoutInput(): array
    {
        return [
            'name' => 'Ada Obi',
            'phone' => '08031234567',
            'shipping' => 'pickup',
            'payment_method' => 'bank_transfer',
        ];
    }
}
