<?php

namespace Wsmallnews\Order;

use Wsmallnews\Order\Exceptions\OrderException;
use Wsmallnews\Support\Contracts\HasSnIdentifiable;
use Wsmallnews\Support\Rocket;

/**
 * Data bus of the order pipeline: pipes read every piece of context from here, never from params.
 * Amounts in radars are integer minor units; convert with fromMinor only when assigning to a model.
 */
class OrderRocket extends Rocket
{
    /** Radar keys: named anchors so no pipe types a bare key. */
    public const RADAR_BUYER = 'buyer';

    public const RADAR_CALC_TYPE = 'calc_type';

    public const RADAR_REQUEST_IDENTIFY = 'request_identify';

    public const RADAR_ORDER_TYPE = 'order_type';

    public const RADAR_RELATE_ITEMS = 'relate_items';

    public const RADAR_ORDER = 'order';

    public const RADAR_ORDER_ITEMS = 'order_items';

    public const RADAR_SCOPEABLE = 'scopeable';

    public const RADAR_TENANT_ID = 'tenant_id';

    public function getBuyer(): ?HasSnIdentifiable
    {
        return $this->getRadar(self::RADAR_BUYER);
    }

    public function setBuyer(?HasSnIdentifiable $buyer): static
    {
        return $this->setRadar(self::RADAR_BUYER, $buyer);
    }

    /** calc = preview on the confirm page, create = real order. */
    public function getCalcType(): string
    {
        return $this->getRadar(self::RADAR_CALC_TYPE, 'calc');
    }

    public function setCalcType(string $calcType): static
    {
        return $this->setRadar(self::RADAR_CALC_TYPE, $calcType);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getRelateItems(): array
    {
        return $this->getRadar(self::RADAR_RELATE_ITEMS, []);
    }

    /**
     * @param  array<int, array<string, mixed>>  $relateItems
     */
    public function setRelateItems(array $relateItems): static
    {
        return $this->setRadar(self::RADAR_RELATE_ITEMS, $relateItems);
    }

    /**
     * @param  array{scope_type: string, scope_id: int}  $scopeable
     */
    public function setScopeable(array $scopeable): static
    {
        return $this->setRadar(self::RADAR_SCOPEABLE, $scopeable);
    }

    /**
     * Data space of the order (order, items and action log share it); fails closed, no default scope.
     *
     * @return array{scope_type: string, scope_id: int}
     */
    public function getScopeable(): array
    {
        $scopeable = $this->getRadar(self::RADAR_SCOPEABLE);

        if (! is_array($scopeable) || blank($scopeable['scope_type'] ?? null) || ! array_key_exists('scope_id', $scopeable)) {
            throw new OrderException('Order scopeable is missing: bind it with OrderCreate::forScopeable() before running the pipeline.');
        }

        return [
            'scope_type' => (string) $scopeable['scope_type'],
            'scope_id' => (int) $scopeable['scope_id'],
        ];
    }

    public function setTenantId(?int $tenantId): static
    {
        return $this->setRadar(self::RADAR_TENANT_ID, $tenantId);
    }

    /** Tenant the order rows belong to; null = platform row. */
    public function getTenantId(): ?int
    {
        $tenantId = $this->getRadar(self::RADAR_TENANT_ID);

        return $tenantId === null ? null : (int) $tenantId;
    }

    public function radarAdditionMinor(string $field, int $minor): static
    {
        return $this->setRadar($field, $this->radarMinor($field) + $minor);
    }

    public function radarMinor(string $field): int
    {
        return (int) $this->getRadar($field, 0);
    }
}
