<?php

declare(strict_types=1);

namespace StoreKeeper\Commerce\Currency;

use StoreKeeper\Commerce\Core\Audit\Actor;
use StoreKeeper\Commerce\Core\Audit\AuditLogger;
use StoreKeeper\Commerce\Core\Brand;
use StoreKeeper\Commerce\Core\Clock;
use StoreKeeper\Commerce\Core\Database\Connection;
use StoreKeeper\Commerce\Core\Exception\ValidationFailed;

/**
 * Selling in more than one currency (D-046).
 *
 * Every price is kept in the base currency. For each extra currency the store
 * sets a rate (naira per one unit, in kobo) and a rounding rule. Conversion is
 * done per unit price, never on a total, so the cart, the order and the
 * payment always add up to the same figure.
 */
final class CurrencyService
{
    /** Currencies a shopper may pay in besides the base, with display names. */
    public const SUPPORTED = [
        'USD' => 'US dollar',
        'GBP' => 'British pound',
        'EUR' => 'Euro',
    ];

    public const ROUNDING = ['exact', 'whole', 'tidy'];

    /** @var array<string,array<string,mixed>>|null */
    private ?array $cache = null;

    public function __construct(
        private readonly Connection $db,
        private readonly AuditLogger $audit,
        private readonly Clock $clock,
    ) {
    }

    public function base(): string
    {
        return Brand::CURRENCY;
    }

    /**
     * Every configured currency, base first.
     *
     * @return list<array<string,mixed>>
     */
    public function all(): array
    {
        $rows = [[
            'code' => $this->base(),
            'name' => 'Nigerian naira',
            'is_base' => true,
            'is_active' => true,
            'ngn_per_unit_kobo' => 100,
            'rounding' => 'exact',
            'gateways' => null,
            'updated_at' => null,
        ]];

        foreach ($this->rows() as $row) {
            $rows[] = $row;
        }

        return $rows;
    }

    /** @return list<string> codes a shopper can choose, base first */
    public function activeCodes(): array
    {
        $codes = [$this->base()];
        foreach ($this->rows() as $row) {
            if ($row['is_active']) {
                $codes[] = $row['code'];
            }
        }

        return $codes;
    }

    public function isActive(string $code): bool
    {
        return in_array(strtoupper($code), $this->activeCodes(), true);
    }

    /** Kobo per one unit of the currency; null when it is not set up. */
    public function rate(string $code): ?int
    {
        $code = strtoupper($code);
        if ($code === $this->base()) {
            return 100;
        }

        $row = $this->rows()[$code] ?? null;

        return $row === null ? null : (int) $row['ngn_per_unit_kobo'];
    }

    /**
     * Convert a base amount into the minor unit of another currency, applying
     * that currency's rounding rule.
     */
    public function convert(int $baseMinor, string $code): int
    {
        $code = strtoupper($code);
        if ($code === $this->base() || $baseMinor === 0) {
            return $baseMinor;
        }

        $row = $this->rows()[$code] ?? null;
        if ($row === null || !$row['is_active']) {
            throw new ValidationFailed(sprintf('Prices are not available in %s.', $code), ['currency' => 'Not offered.']);
        }

        return self::applyRate($baseMinor, (int) $row['ngn_per_unit_kobo'], (string) $row['rounding']);
    }

    /**
     * Pure conversion: base minor units at `rate` kobo per foreign unit,
     * giving foreign minor units (cents, pence).
     */
    public static function applyRate(int $baseMinor, int $rate, string $rounding): int
    {
        if ($rate < 1) {
            throw new ValidationFailed('The exchange rate must be positive.');
        }

        $negative = $baseMinor < 0;
        $amount = abs($baseMinor);

        $result = match ($rounding) {
            // Nearest cent, half up.
            'exact' => intdiv($amount * 200 + $rate, 2 * $rate),
            // Up to the next whole unit: $53.13 becomes $54.
            'whole' => intdiv($amount + $rate - 1, $rate) * 100,
            // Up to the next multiple of five units: $53.13 becomes $55.
            'tidy' => intdiv(intdiv($amount + $rate - 1, $rate) + 4, 5) * 500,
            default => throw new ValidationFailed('Unknown rounding rule.', ['rounding' => $rounding]),
        };

        return $negative ? -$result : $result;
    }

    /**
     * Which gateways may take payment in this currency; null means any.
     *
     * @return list<string>|null
     */
    public function gatewaysFor(string $code): ?array
    {
        $code = strtoupper($code);
        if ($code === $this->base()) {
            return null;
        }

        $row = $this->rows()[$code] ?? null;

        return $row === null ? [] : $row['gateways'];
    }

    /**
     * A cart summary (base currency) restated in `code`. Unit prices are
     * converted, then multiplied, exactly as an order would be.
     *
     * @param array<string,mixed> $summary
     * @return array<string,mixed>
     */
    public function present(array $summary, string $code): array
    {
        $code = strtoupper($code);
        if ($code === $this->base()) {
            $summary['currency'] = $code;

            return $summary;
        }

        $subtotal = 0;
        foreach ($summary['lines'] as $index => $line) {
            $unit = $this->convert((int) $line['unit_price_kobo'], $code);
            $summary['lines'][$index]['unit_price_kobo'] = $unit;
            $summary['lines'][$index]['line_total_kobo'] = $unit * (int) $line['qty'];
            $subtotal += $unit * (int) $line['qty'];
        }

        $summary['subtotal_kobo'] = $subtotal;
        $summary['currency'] = $code;

        return $summary;
    }

    /**
     * Add or change a currency.
     *
     * @param array<string,mixed> $input ngn_per_unit (naira, may have kobo), rounding, is_active, gateways
     * @return array<string,mixed>
     */
    public function save(string $code, array $input, Actor $actor): array
    {
        $code = strtoupper(trim($code));
        if (!isset(self::SUPPORTED[$code])) {
            throw new ValidationFailed('Choose a currency the store can take.', ['code' => 'Use USD, GBP or EUR.']);
        }

        $rate = $this->rateFromInput($input);
        $rounding = (string) ($input['rounding'] ?? 'whole');
        if (!in_array($rounding, self::ROUNDING, true)) {
            throw new ValidationFailed('Choose how converted prices are rounded.', ['rounding' => 'Unknown rule.']);
        }

        $gateways = null;
        if (isset($input['gateways']) && is_array($input['gateways'])) {
            $gateways = array_values(array_unique(array_filter(array_map(
                static fn ($slug): string => preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $slug)) ?? '',
                $input['gateways']
            ))));
        }

        $existing = $this->rows()[$code] ?? null;
        $data = [
            'ngn_per_unit_kobo' => $rate,
            'rounding' => $rounding,
            'is_active' => array_key_exists('is_active', $input) ? (int) (bool) $input['is_active'] : 1,
            'gateways' => $gateways === null ? null : implode(',', $gateways),
            'updated_at' => $this->clock->nowString(),
        ];
        $table = $this->db->prefix() . 'currencies';

        if ($existing === null) {
            $this->db->insert($table, ['code' => $code] + $data);
        } else {
            $this->db->update($table, $data, ['code' => $code]);
        }

        $this->cache = null;
        $this->audit->log($actor, 'currency.saved', 'currency', $code, $existing, ['code' => $code] + $data);

        return $this->rows()[$code];
    }

    /** @param array<string,mixed> $input */
    private function rateFromInput(array $input): int
    {
        if (isset($input['ngn_per_unit_kobo'])) {
            $rate = (int) $input['ngn_per_unit_kobo'];
        } else {
            $raw = str_replace([',', ' '], '', (string) ($input['ngn_per_unit'] ?? ''));
            if (!is_numeric($raw)) {
                throw new ValidationFailed('Enter how many naira one unit is worth.', ['ngn_per_unit' => 'Required.']);
            }
            $rate = (int) round(((float) $raw) * 100);
        }

        if ($rate < 100 || $rate > 100_000_000) {
            throw new ValidationFailed('That exchange rate does not look right.', ['ngn_per_unit' => 'Between ₦1 and ₦1,000,000.']);
        }

        return $rate;
    }

    /** @return array<string,array<string,mixed>> */
    private function rows(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }

        $this->cache = [];
        $rows = $this->db->select(sprintf('SELECT * FROM %scurrencies ORDER BY code', $this->db->prefix()));
        foreach ($rows as $row) {
            $code = (string) $row['code'];
            $gateways = $row['gateways'] === null || $row['gateways'] === ''
                ? null
                : array_values(array_filter(explode(',', (string) $row['gateways'])));
            $this->cache[$code] = [
                'code' => $code,
                'name' => self::SUPPORTED[$code] ?? $code,
                'is_base' => false,
                'is_active' => (bool) $row['is_active'],
                'ngn_per_unit_kobo' => (int) $row['ngn_per_unit_kobo'],
                'rounding' => (string) $row['rounding'],
                'gateways' => $gateways,
                'updated_at' => (string) $row['updated_at'],
            ];
        }

        return $this->cache;
    }
}
