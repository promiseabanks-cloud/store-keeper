<?php

declare(strict_types=1);

namespace StoreKeeper\Commerce\Fulfilment;

use StoreKeeper\Commerce\Catalog\CatalogRepository;
use StoreKeeper\Commerce\Core\Clock;
use StoreKeeper\Commerce\Core\Database\Connection;
use StoreKeeper\Commerce\Inventory\InventoryService;

/**
 * What a shopper can buy right now, by fulfilment mode (D-045).
 *
 * Stock items are limited by the stock ledger, exactly as before. A
 * made-to-order item is limited only by its weekly production limit, counted
 * from non-cancelled orders placed since Monday 00:00 UTC; with no limit it is
 * always available. A bespoke item is never available to a cart.
 */
final class FulfilmentPolicy
{
    /** Stand-in for "no limit" so callers can keep comparing integers. */
    public const UNLIMITED = 1_000_000;

    public function __construct(
        private readonly Connection $db,
        private readonly CatalogRepository $catalog,
        private readonly InventoryService $inventory,
        private readonly Clock $clock,
    ) {
    }

    /** @return array<string,mixed>|null */
    public function productForVariant(int $variantId): ?array
    {
        $variant = $this->catalog->variant($variantId);

        return $variant === null ? null : $this->catalog->product((int) $variant['product_id']);
    }

    public function available(int $variantId): int
    {
        return $this->availableMany([$variantId])[$variantId] ?? 0;
    }

    /**
     * @param list<int> $variantIds
     * @return array<int,int>
     */
    public function availableMany(array $variantIds): array
    {
        $stockIds = [];
        $result = [];

        foreach (array_unique($variantIds) as $variantId) {
            $product = $this->productForVariant($variantId);
            $mode = Fulfilment::mode($product);

            if ($mode === Fulfilment::STOCK || $product === null) {
                $stockIds[] = $variantId;
                continue;
            }

            if ($mode === Fulfilment::BESPOKE) {
                $result[$variantId] = 0;
                continue;
            }

            $result[$variantId] = $this->capacityLeft($product);
        }

        if ($stockIds !== []) {
            $result += $this->inventory->availableOnlineMany($stockIds);
        }

        return $result;
    }

    /**
     * Pieces of a made-to-order product still open for this week.
     *
     * @param array<string,mixed> $product
     */
    public function capacityLeft(array $product): int
    {
        if ($product['weekly_capacity'] === null || $product['weekly_capacity'] === '') {
            return self::UNLIMITED;
        }

        $used = (int) $this->db->scalar(
            sprintf(
                "SELECT COALESCE(SUM(oi.qty_pieces), 0)
                   FROM %sorder_items oi
                   JOIN %sorders o ON o.id = oi.order_id
                   JOIN %svariants v ON v.id = oi.variant_id
                  WHERE v.product_id = ?
                    AND oi.fulfilment_mode = 'made_to_order'
                    AND o.status <> 'cancelled'
                    AND o.created_at >= ?",
                $this->db->prefix(),
                $this->db->prefix(),
                $this->db->prefix()
            ),
            [(int) $product['id'], $this->weekStart()]
        );

        return max(0, (int) $product['weekly_capacity'] - $used);
    }

    /** Monday 00:00 UTC of the current week, as DATETIME(3). */
    public function weekStart(): string
    {
        $now = $this->clock->now();
        $monday = $now->modify('monday this week')->setTime(0, 0);

        return $monday->format('Y-m-d H:i:s.v');
    }

    public function readyBy(?array $product): ?string
    {
        return Fulfilment::readyBy($product, $this->clock->now());
    }
}
