<?php

declare(strict_types=1);

/**
 * D-045 Fulfilment modes for fashion and other made-after-purchase goods.
 *
 * A product is sold from stock (the default, as before), made to order after
 * payment, or bespoke (quote first, never added to a cart). Made-to-order
 * products carry a lead time, an optional weekly production limit and whether
 * the buyer must give body measurements. Order lines remember the mode, the
 * measurements given and the date the piece is promised for. Customers can
 * keep saved measurement profiles.
 */
return static function (string $prefix): array {
    return [
        "ALTER TABLE {p}products
            ADD COLUMN fulfilment_mode ENUM('stock','made_to_order','bespoke') NOT NULL DEFAULT 'stock' AFTER allow_backorder,
            ADD COLUMN lead_time_min_days SMALLINT UNSIGNED NULL AFTER fulfilment_mode,
            ADD COLUMN lead_time_max_days SMALLINT UNSIGNED NULL AFTER lead_time_min_days,
            ADD COLUMN weekly_capacity INT UNSIGNED NULL AFTER lead_time_max_days,
            ADD COLUMN measurements ENUM('none','optional','required') NOT NULL DEFAULT 'none' AFTER weekly_capacity,
            ADD COLUMN size_chart VARCHAR(100) NULL AFTER measurements",

        "ALTER TABLE {p}cart_items
            ADD COLUMN measurements TEXT NULL AFTER qty",

        "ALTER TABLE {p}order_items
            ADD COLUMN fulfilment_mode ENUM('stock','made_to_order','bespoke') NOT NULL DEFAULT 'stock' AFTER location_id,
            ADD COLUMN measurements TEXT NULL AFTER fulfilment_mode,
            ADD COLUMN ready_by DATE NULL AFTER measurements,
            ADD KEY mode_ready (fulfilment_mode, ready_by)",

        "CREATE TABLE IF NOT EXISTS {p}customer_measurements (
            id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            customer_id BIGINT UNSIGNED NOT NULL,
            label VARCHAR(100) NOT NULL,
            unit ENUM('cm','in') NOT NULL DEFAULT 'cm',
            measurements TEXT NOT NULL,
            created_at DATETIME(3) NOT NULL,
            updated_at DATETIME(3) NOT NULL,
            KEY customer (customer_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
    ];
};
