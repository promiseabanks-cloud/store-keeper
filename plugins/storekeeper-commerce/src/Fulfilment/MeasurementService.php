<?php

declare(strict_types=1);

namespace StoreKeeper\Commerce\Fulfilment;

use StoreKeeper\Commerce\Core\Audit\Actor;
use StoreKeeper\Commerce\Core\Audit\AuditLogger;
use StoreKeeper\Commerce\Core\Clock;
use StoreKeeper\Commerce\Core\Database\Connection;
use StoreKeeper\Commerce\Core\Exception\NotFound;
use StoreKeeper\Commerce\Core\Exception\ValidationFailed;

/**
 * Saved measurement profiles on a customer (D-045): "My measurements",
 * "Mum", "Bridesmaid 2". The values follow the same rules as a cart line, so a
 * saved profile can be dropped onto a made-to-order piece unchanged.
 */
final class MeasurementService
{
    private const MAX_PROFILES = 12;

    public function __construct(
        private readonly Connection $db,
        private readonly AuditLogger $audit,
        private readonly Clock $clock,
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function forCustomer(int $customerId): array
    {
        $rows = $this->db->select(
            sprintf('SELECT * FROM %scustomer_measurements WHERE customer_id = ? ORDER BY updated_at DESC, id DESC', $this->db->prefix()),
            [$customerId]
        );

        return array_map([$this, 'shape'], $rows);
    }

    /**
     * Create a profile, or update one when `id` is given.
     *
     * @param array<string,mixed> $input label, unit, values, note, optional id
     * @return array<string,mixed>
     */
    public function save(int $customerId, array $input, Actor $actor): array
    {
        $label = trim((string) ($input['label'] ?? ''));
        if ($label === '') {
            $label = 'My measurements';
        }
        $label = substr($label, 0, 100);

        $clean = Fulfilment::measurements([
            'unit' => $input['unit'] ?? 'cm',
            'values' => $input['values'] ?? [],
            'note' => $input['note'] ?? '',
        ], true);
        $json = json_encode($clean, JSON_THROW_ON_ERROR);
        $now = $this->clock->nowString();
        $table = $this->db->prefix() . 'customer_measurements';

        if (!empty($input['id'])) {
            $id = (int) $input['id'];
            $existing = $this->find($customerId, $id);
            $this->db->update($table, [
                'label' => $label,
                'unit' => $clean['unit'],
                'measurements' => $json,
                'updated_at' => $now,
            ], ['id' => $id]);
            $this->audit->log($actor, 'customer.measurements_updated', 'customer', $customerId, ['id' => $id, 'label' => $existing['label']], ['id' => $id, 'label' => $label]);

            return $this->find($customerId, $id);
        }

        $count = (int) $this->db->scalar(sprintf('SELECT COUNT(*) FROM %s WHERE customer_id = ?', $table), [$customerId]);
        if ($count >= self::MAX_PROFILES) {
            throw new ValidationFailed(sprintf('A customer can keep up to %d measurement profiles.', self::MAX_PROFILES), ['label' => 'Too many profiles.']);
        }

        $id = $this->db->insert($table, [
            'customer_id' => $customerId,
            'label' => $label,
            'unit' => $clean['unit'],
            'measurements' => $json,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->audit->log($actor, 'customer.measurements_added', 'customer', $customerId, null, ['id' => $id, 'label' => $label]);

        return $this->find($customerId, $id);
    }

    public function delete(int $customerId, int $id, Actor $actor): void
    {
        $existing = $this->find($customerId, $id);
        $this->db->execute(sprintf('DELETE FROM %scustomer_measurements WHERE id = ? AND customer_id = ?', $this->db->prefix()), [$id, $customerId]);
        $this->audit->log($actor, 'customer.measurements_deleted', 'customer', $customerId, ['id' => $id, 'label' => $existing['label']], null);
    }

    /** @return array<string,mixed> */
    public function find(int $customerId, int $id): array
    {
        $row = $this->db->first(
            sprintf('SELECT * FROM %scustomer_measurements WHERE id = ? AND customer_id = ?', $this->db->prefix()),
            [$id, $customerId]
        );
        if ($row === null) {
            throw new NotFound('measurement profile', $id);
        }

        return $this->shape($row);
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private function shape(array $row): array
    {
        $data = json_decode((string) $row['measurements'], true) ?: [];

        return [
            'id' => (int) $row['id'],
            'label' => (string) $row['label'],
            'unit' => (string) $row['unit'],
            'values' => $data['values'] ?? [],
            'note' => $data['note'] ?? null,
            'updated_at' => (string) $row['updated_at'],
        ];
    }
}
