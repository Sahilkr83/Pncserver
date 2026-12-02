<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Services\Adapters;

use App\Models\Product;
use App\Models\Service;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\Trial;

/**
 * Fallback for products without a safe automatic lifecycle.
 * Create / delete / verify are done by an administrator, who confirms them in the
 * admin panel. Nothing here can report a deletion as confirmed.
 */
class ManualAdapter implements TrialAdapter
{
    public function key(): string
    {
        return 'manual';
    }

    public function label(): string
    {
        return 'Manual (administrator managed)';
    }

    public function capabilities(): array
    {
        return ['create' => false, 'suspend' => false, 'delete' => false, 'verify_deletion' => false, 'status' => false];
    }

    public function supportsProduct(Product $product): bool
    {
        return true;
    }

    public function create(Trial $trial, Service $service): void
    {
        throw UnsupportedOperation::for($this->key(), 'create');
    }

    public function suspend(Trial $trial, Service $service): void
    {
        throw UnsupportedOperation::for($this->key(), 'suspend');
    }

    public function captureRefs(Trial $trial, Service $service): array
    {
        return [];
    }

    public function delete(Trial $trial, Service $service): void
    {
        throw UnsupportedOperation::for($this->key(), 'delete');
    }

    public function verifyDeleted(Trial $trial, Service $service, array $refs): ?bool
    {
        return null;
    }

    public function status(Trial $trial, Service $service): ?string
    {
        return null;
    }
}
