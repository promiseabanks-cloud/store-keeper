<?php

declare(strict_types=1);

namespace StoreKeeper\Commerce\Fulfilment;

use StoreKeeper\Commerce\Core\Exception\ValidationFailed;

/**
 * The rules for how a product reaches the buyer (D-045). Pure functions: no
 * database, so the catalogue, cart and order engine read the same answers.
 */
final class Fulfilment
{
    public const STOCK = 'stock';
    public const MADE_TO_ORDER = 'made_to_order';
    public const BESPOKE = 'bespoke';

    public const MODES = [self::STOCK, self::MADE_TO_ORDER, self::BESPOKE];

    public const MEASUREMENTS_NONE = 'none';
    public const MEASUREMENTS_OPTIONAL = 'optional';
    public const MEASUREMENTS_REQUIRED = 'required';

    /**
     * Body measurements a buyer may give, in the unit they choose. A store can
     * ask for any subset; unknown keys are refused so a typo never reaches the
     * workshop as a silent blank.
     */
    public const MEASUREMENT_FIELDS = [
        'bust' => 'Bust',
        'underbust' => 'Under bust',
        'waist' => 'Waist',
        'hips' => 'Hips',
        'shoulder' => 'Shoulder width',
        'arm_length' => 'Arm length',
        'bicep' => 'Bicep',
        'neck' => 'Neck',
        'back_length' => 'Nape to waist',
        'dress_length' => 'Dress length',
        'trouser_length' => 'Trouser length',
        'inseam' => 'Inseam',
        'thigh' => 'Thigh',
        'height' => 'Height',
    ];

    /** The default when a product has no explicit mode. */
    public static function mode(?array $product): string
    {
        $mode = (string) ($product['fulfilment_mode'] ?? self::STOCK);

        return in_array($mode, self::MODES, true) ? $mode : self::STOCK;
    }

    public static function usesStock(?array $product): bool
    {
        return self::mode($product) === self::STOCK;
    }

    /** Bespoke pieces are quoted first and can never go straight into a cart. */
    public static function canAddToCart(?array $product): bool
    {
        return self::mode($product) !== self::BESPOKE;
    }

    /**
     * Normalise the fulfilment columns of a product write.
     *
     * @param array<string,mixed> $input
     * @return array<string,mixed> only the columns present or implied by the mode
     */
    public static function productColumns(array $input): array
    {
        $mode = (string) ($input['fulfilment_mode'] ?? self::STOCK);
        if (!in_array($mode, self::MODES, true)) {
            throw new ValidationFailed('Choose how this product is fulfilled.', ['fulfilment_mode' => 'Unknown mode.']);
        }

        $min = self::optionalDays($input, 'lead_time_min_days');
        $max = self::optionalDays($input, 'lead_time_max_days');
        if ($min !== null && $max !== null && $max < $min) {
            throw new ValidationFailed('The longest lead time cannot be shorter than the shortest.', ['lead_time_max_days' => 'Too short.']);
        }
        if ($mode === self::MADE_TO_ORDER && $min === null && $max === null) {
            throw new ValidationFailed('A made-to-order product needs a lead time.', ['lead_time_min_days' => 'Required.']);
        }

        $capacity = null;
        if (isset($input['weekly_capacity']) && $input['weekly_capacity'] !== '' && $input['weekly_capacity'] !== null) {
            $capacity = (int) $input['weekly_capacity'];
            if ($capacity < 1) {
                throw new ValidationFailed('Weekly capacity must be at least 1, or left empty for no limit.', ['weekly_capacity' => 'Too small.']);
            }
        }

        $measurements = (string) ($input['measurements'] ?? self::MEASUREMENTS_NONE);
        if (!in_array($measurements, [self::MEASUREMENTS_NONE, self::MEASUREMENTS_OPTIONAL, self::MEASUREMENTS_REQUIRED], true)) {
            throw new ValidationFailed('Choose whether measurements are needed.', ['measurements' => 'Unknown value.']);
        }
        if ($mode === self::STOCK && $measurements !== self::MEASUREMENTS_NONE) {
            throw new ValidationFailed('Stock items are sold in fixed sizes; measurements apply to made-to-order pieces.', ['measurements' => 'Not for stock items.']);
        }

        $sizeChart = isset($input['size_chart']) ? trim((string) $input['size_chart']) : '';

        return [
            'fulfilment_mode' => $mode,
            'lead_time_min_days' => $mode === self::STOCK ? null : $min,
            'lead_time_max_days' => $mode === self::STOCK ? null : ($max ?? $min),
            'weekly_capacity' => $mode === self::MADE_TO_ORDER ? $capacity : null,
            'measurements' => $measurements,
            'size_chart' => $sizeChart === '' ? null : substr($sizeChart, 0, 100),
        ];
    }

    /**
     * Validate a buyer's measurements: known fields, a unit, positive numbers
     * within human range. Returns the canonical array stored as JSON.
     *
     * @param mixed $raw
     * @return array{unit:string,values:array<string,float>,note?:string}|null null when nothing was given
     */
    public static function measurements(mixed $raw, bool $required): ?array
    {
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : null;
        }

        $values = is_array($raw) ? ($raw['values'] ?? $raw) : [];
        $unit = is_array($raw) ? (string) ($raw['unit'] ?? 'cm') : 'cm';
        $note = is_array($raw) && isset($raw['note']) ? trim((string) $raw['note']) : '';

        if (!in_array($unit, ['cm', 'in'], true)) {
            throw new ValidationFailed('Measurements must be in centimetres or inches.', ['measurements' => 'Unknown unit.']);
        }

        $clean = [];
        $max = $unit === 'cm' ? 260.0 : 102.0;
        foreach ((array) $values as $key => $value) {
            if (in_array($key, ['unit', 'note', 'values'], true) || $value === '' || $value === null) {
                continue;
            }
            if (!array_key_exists((string) $key, self::MEASUREMENT_FIELDS)) {
                throw new ValidationFailed('That measurement is not one we take.', ['measurements.' . $key => 'Unknown field.']);
            }
            if (!is_numeric($value) || (float) $value <= 0 || (float) $value > $max) {
                throw new ValidationFailed(
                    sprintf('%s must be a number between 1 and %d %s.', self::MEASUREMENT_FIELDS[$key], (int) $max, $unit),
                    ['measurements.' . $key => 'Out of range.']
                );
            }
            $clean[(string) $key] = round((float) $value, 1);
        }

        if ($clean === []) {
            if ($required) {
                throw new ValidationFailed('This piece is made to your measurements; please add them.', ['measurements' => 'Required.']);
            }

            return null;
        }

        $result = ['unit' => $unit, 'values' => $clean];
        if ($note !== '') {
            $result['note'] = substr($note, 0, 500);
        }

        return $result;
    }

    /**
     * The date a made-to-order piece is promised for: order date plus the
     * longest lead time, in calendar days.
     */
    public static function readyBy(?array $product, \DateTimeImmutable $orderedAt): ?string
    {
        if (self::mode($product) === self::STOCK) {
            return null;
        }

        $days = (int) ($product['lead_time_max_days'] ?? $product['lead_time_min_days'] ?? 0);
        if ($days <= 0) {
            return null;
        }

        return $orderedAt->modify(sprintf('+%d days', $days))->format('Y-m-d');
    }

    /** "Ships in 14–21 days" style copy for the storefront and emails. */
    public static function leadTimeLabel(?array $product): ?string
    {
        if (self::mode($product) === self::STOCK) {
            return null;
        }

        $min = isset($product['lead_time_min_days']) ? (int) $product['lead_time_min_days'] : 0;
        $max = isset($product['lead_time_max_days']) ? (int) $product['lead_time_max_days'] : 0;
        if ($min <= 0 && $max <= 0) {
            return null;
        }
        if ($min > 0 && $max > $min) {
            return sprintf('Made for you in %d–%d days', $min, $max);
        }

        return sprintf('Made for you in %d days', max($min, $max));
    }

    /** @param array<string,mixed> $input */
    private static function optionalDays(array $input, string $key): ?int
    {
        if (!isset($input[$key]) || $input[$key] === '' || $input[$key] === null) {
            return null;
        }

        $days = (int) $input[$key];
        if ($days < 1 || $days > 365) {
            throw new ValidationFailed('Lead times are between 1 and 365 days.', [$key => 'Out of range.']);
        }

        return $days;
    }
}
