<?php

declare(strict_types=1);

namespace StoreKeeper\Commerce\Tests\Integration;

use PHPUnit\Framework\TestCase;
use StoreKeeper\Commerce\Checkout\CheckoutService;
use StoreKeeper\Commerce\Core\Exception\ValidationFailed;
use StoreKeeper\Commerce\Currency\CurrencyService;
use StoreKeeper\Commerce\Tests\Support\TestStore;

/**
 * D-046: one catalogue priced in naira, sold in other currencies at rates the
 * store sets, and shipped to countries the store has zones for.
 */
final class InternationalTest extends TestCase
{
    private TestStore $store;

    private int $locationId;

    protected function setUp(): void
    {
        $this->store = TestStore::create();
        $this->store->seedGroups();
        $this->locationId = (int) $this->store->seedLocation()['id'];
    }

    public function testRoundingRules(): void
    {
        // ₦85,000 at ₦1,600 to the dollar is $53.125.
        self::assertSame(5313, CurrencyService::applyRate(8_500_000, 160_000, 'exact'));
        self::assertSame(5400, CurrencyService::applyRate(8_500_000, 160_000, 'whole'));
        self::assertSame(5500, CurrencyService::applyRate(8_500_000, 160_000, 'tidy'));
        // An exact multiple is not pushed up.
        self::assertSame(5000, CurrencyService::applyRate(8_000_000, 160_000, 'whole'));
        self::assertSame(5000, CurrencyService::applyRate(8_000_000, 160_000, 'tidy'));
    }

    public function testOnlySupportedCurrenciesWithSaneRatesCanBeSaved(): void
    {
        $saved = $this->store->currencies->save('usd', ['ngn_per_unit' => '1,600', 'rounding' => 'whole'], $this->store->actor());
        self::assertSame(160_000, $saved['ngn_per_unit_kobo']);
        self::assertSame(['NGN', 'USD'], $this->store->currencies->activeCodes());

        $this->expectException(ValidationFailed::class);
        $this->store->currencies->save('JPY', ['ngn_per_unit' => '10'], $this->store->actor());
    }

    public function testAnOrderInDollarsIsConvertedPerUnitAndRemembersTheRate(): void
    {
        $this->usd();
        $seed = $this->store->seedProduct($this->locationId, 8_500_000, 5);

        $result = $this->store->orders->create([
            'channel' => 'web',
            'currency' => 'USD',
            'lines' => [['variant_id' => (int) $seed['variant']['id'], 'qty' => 2]],
            'idempotency_key' => 'intl-' . 2,
            'payment_method' => 'bank_transfer',
        ], $this->store->actor());

        self::assertSame('USD', $result['order']['currency']);
        self::assertSame(160_000, (int) $result['order']['fx_ngn_per_unit_kobo']);
        self::assertSame(5400, (int) $result['items'][0]['unit_price_kobo']);
        self::assertSame(10800, (int) $result['order']['subtotal_kobo']);
    }

    public function testAnInactiveCurrencyIsRefused(): void
    {
        $this->store->currencies->save('GBP', ['ngn_per_unit' => '2000', 'is_active' => false], $this->store->actor());
        $seed = $this->store->seedProduct($this->locationId, 500000, 5);

        $this->expectException(ValidationFailed::class);
        $this->store->orders->create([
            'currency' => 'GBP',
            'lines' => [['variant_id' => (int) $seed['variant']['id'], 'qty' => 1]],
        ], $this->store->actor());
    }

    public function testTheCartTotalMatchesTheOrderTotal(): void
    {
        $this->usd();
        $seed = $this->store->seedProduct($this->locationId, 1_234_500, 5);
        $token = hash('sha256', 'usd-cart');
        $cart = $this->store->cart->open($token);
        $this->store->cart->add($cart, ['variant_id' => (int) $seed['variant']['id'], 'qty' => 3], null);

        $cart = $this->store->cartRepository->byTokenHash($token);
        self::assertSame('USD', $this->store->checkout->setCurrency($cart, 'usd'));
        $cart = $this->store->cartRepository->byTokenHash($token);

        $shown = $this->store->checkout->present(
            $this->store->cart->summary($cart, null),
            $this->store->checkout->currencyFor($cart)
        );

        $order = $this->store->orders->create([
            'currency' => 'USD',
            'lines' => [['variant_id' => (int) $seed['variant']['id'], 'qty' => 3]],
            'idempotency_key' => 'intl-' . 3,
        ], $this->store->actor())['order'];

        self::assertSame('USD', $shown['currency']);
        self::assertSame((int) $order['subtotal_kobo'], $shown['subtotal_kobo']);
    }

    public function testBankTransferIsOnlyOfferedInNaira(): void
    {
        $this->usd(['flutterwave']);
        $checkout = $this->checkoutWithGateways(['paystack', 'flutterwave']);

        self::assertSame(['bank_transfer', 'paystack', 'flutterwave'], array_column($checkout->paymentOptions('NGN'), 'id'));
        self::assertSame(['flutterwave'], array_column($checkout->paymentOptions('USD'), 'id'));
    }

    public function testCountryZonesDecideWhereTheStoreShipsAbroad(): void
    {
        $this->store->shipping->seedDefaults($this->store->actor());
        $uk = $this->store->shipping->createZone([
            'name' => 'United Kingdom',
            'areas' => [['country' => 'GB']],
        ], $this->store->actor());
        $this->store->shipping->createMethod([
            'zone_id' => (int) $uk['id'],
            'name' => 'DHL Express',
            'type' => 'flat',
            'config' => ['amount_kobo' => 4_800_000],
        ], $this->store->actor());

        self::assertSame((int) $uk['id'], (int) $this->store->shipping->resolveZone(null, null, 'gb')['id']);
        self::assertNull($this->store->shipping->resolveZone(null, null, 'US'), 'The Nigerian catch-all does not cover other countries');
        self::assertNotNull($this->store->shipping->resolveZone('Lagos', 'Ikeja', null));

        $this->store->currencies->save('GBP', ['ngn_per_unit' => '2000', 'rounding' => 'whole'], $this->store->actor());
        $options = $this->store->checkout->optionsIn(
            $this->store->checkout->shippingOptions(null, null, null, ['subtotal_kobo' => 0, 'weight_grams' => 0], 'GB'),
            'GBP'
        );
        $express = array_values(array_filter($options, static fn (array $o): bool => $o['label'] === 'DHL Express'));

        self::assertCount(1, $express);
        self::assertSame(2400, $express[0]['amount_kobo'], '₦48,000 at ₦2,000 is £24');
    }

    public function testAnAddressAbroadNeedsACountryCodeOnThePhone(): void
    {
        $seed = $this->store->seedProduct($this->locationId, 500000, 5);
        $token = hash('sha256', 'abroad');
        $cart = $this->store->cart->open($token);
        $this->store->cart->add($cart, ['variant_id' => (int) $seed['variant']['id'], 'qty' => 1], null);

        try {
            $this->store->checkout->place([
                'name' => 'Ada Obi',
                'phone' => '07700900123',
                'country' => 'GB',
                'shipping' => 'pickup',
            ], $token, null);
            self::fail('A local-format foreign phone should be refused.');
        } catch (ValidationFailed $error) {
            self::assertArrayHasKey('phone', $error->context()['errors']);
        }
    }

    /** @param list<string>|null $gateways */
    private function usd(?array $gateways = null): void
    {
        $input = ['ngn_per_unit' => '1600', 'rounding' => 'whole'];
        if ($gateways !== null) {
            $input['gateways'] = $gateways;
        }
        $this->store->currencies->save('USD', $input, $this->store->actor());
    }

    /** @param list<string> $slugs */
    private function checkoutWithGateways(array $slugs): CheckoutService
    {
        return new CheckoutService(
            $this->store->cartRepository,
            $this->store->cart,
            $this->store->orders,
            $this->store->customerRepository,
            0,
            $slugs,
            null,
            $this->store->shipping,
            $this->store->currencies
        );
    }
}
