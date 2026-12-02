<?php

namespace Paymenter\Extensions\Others\PNCFreeTrial\Services\Adapters;

use App\Models\Product;
use App\Models\Service;
use Paymenter\Extensions\Others\PNCFreeTrial\Models\Trial;

/**
 * Provisioning adapter contract.
 *
 * Adapters only call the provider extension's own supported entry points
 * (ExtensionHelper::createServer / suspendServer / terminateServer and the
 * provider's own API clients). They never write provider tables directly.
 *
 * Rules every adapter must follow:
 *  - delete() must throw on failure and must be safe to call twice (idempotent).
 *  - verifyDeleted() must return true ONLY on positive confirmation from the provider.
 *    false = resource still exists, null = could not be verified (never treated as deleted).
 */
interface TrialAdapter
{
    public function key(): string;

    public function label(): string;

    /** @return array{create:bool,suspend:bool,delete:bool,verify_deletion:bool,status:bool} */
    public function capabilities(): array;

    /** Does this adapter know how to handle services of the given product? */
    public function supportsProduct(Product $product): bool;

    public function create(Trial $trial, Service $service): void;

    public function suspend(Trial $trial, Service $service): void;

    /** Capture provider identifiers BEFORE deletion; they are needed to verify afterwards. */
    public function captureRefs(Trial $trial, Service $service): array;

    public function delete(Trial $trial, Service $service): void;

    public function verifyDeleted(Trial $trial, Service $service, array $refs): ?bool;

    /** Provider-side status string, or null when unknown / unsupported. */
    public function status(Trial $trial, Service $service): ?string;
}
