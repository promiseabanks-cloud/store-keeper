<?php

declare(strict_types=1);

/**
 * D-046 Selling abroad.
 *
 * Prices stay in the base currency (NGN). The store sets an exchange rate per
 * extra currency it accepts, and a rounding rule so converted prices look
 * deliberate. A cart carries the shopper's chosen currency; an order is
 * charged in that currency and remembers the rate it was converted at.
 * Shipping zones can now cover whole countries, not just Nigerian states.
 */
return static function (string $prefix): array {
    return [
        "CREATE TABLE IF NOT EXISTS {p}currencies (
            code CHAR(3) NOT NULL PRIMARY KEY,
            ngn_per_unit_kobo BIGINT UNSIGNED NOT NULL,
            rounding ENUM('exact','whole','tidy') NOT NULL DEFAULT 'whole',
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            gateways VARCHAR(255) NULL,
            updated_at DATETIME(3) NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",

        "ALTER TABLE {p}shipping_zone_areas
            ADD COLUMN country CHAR(2) NOT NULL DEFAULT 'NG' AFTER zone_id,
            MODIFY state VARCHAR(50) NULL,
            ADD KEY country_area (country, state)",

        "ALTER TABLE {p}orders
            ADD COLUMN fx_ngn_per_unit_kobo BIGINT UNSIGNED NULL AFTER currency",
    ];
};
