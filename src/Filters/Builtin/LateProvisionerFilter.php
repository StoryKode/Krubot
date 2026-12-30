<?php

declare(strict_types=1);

namespace KrubiK\Filters\Builtin;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\TitanFilter;
use KrubiK\Filters\Core\Enums\MagicDNA;

use KrubiK\Invocation\{
    ActionArmory, PrimedAction,
    Result, InvocationContext
};

/**
 * Class LateProvisionerFilter
 * 
 * A high-performance, lazy-loading provision|filter wrapper for dynamic routing.
 * Optimized for PHP 8.2+ readonly properties and type safety.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class LateProvisionerFilter extends Filter
{
    private function __construct(
        private readonly PrimedAction $provisioner,
        private readonly string $provisionerName,
    ) {}

    public static function make(PrimedAction $provisioner, string $provisionerName)
    {
        return new self($provisioner, $provisionerName);
    }

    /**
     * @param mixed $update
     * @param array<string, mixed> $context
     * @return bool|array|Result|FilterAdaptor
    */
    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        $filterContext = $context['filter_context'] ?? $context['fc'] ?? null;

        // Defensive build for downstream filters (F::roleGate, AccessFilter, ...)

        // ⚡ Lazyly-builds InvocationContext when caller didn't provide one.
        // This is the design contract: filters that need filter_context build it
        // themselves from the raw $context['bot'] + $context['message'] ingredients.
        if (!$filterContext instanceof InvocationContext) {
            $bot = $context['bot'] ?? null;
            $msg = $context['message'] ?? null;
            $filterContext = InvocationContext::make(
                message: $msg instanceof \KrubiK\DTOs\Message ? $msg : null,
                bot: $bot instanceof \KrubiK\Krubot ? $bot : null,
                kind: MagicDNA::Provisioner->value,
                value: $update,
                initialValue: $update,
                rawUpdate: $update,
                runtimeContext: $context,
                primaryValue: true,
            );

            // ⚡ Make filter_context available to downstream filters (resolveResult)
            // and to any FilterAdaptor the provisioner returns.
            $context['filter_context'] = $filterContext;
        }

        $runtimeResult = ActionArmory::launch($this->provisioner, $filterContext);

        return $this->resolveResult($runtimeResult, $update, $context);
    }

    /**
     * Resolves the result monad, booleans, or nested FilterAdaptors.
    */
    private function resolveResult(mixed $result, mixed $update, array $context): bool|array|Result|FilterAdaptor
    {
        return match (true) {
            // Fast bool path
            \is_bool($result) || \is_array($result)  => $result,

            // Normalize and delegate Non-bool results::

            // Result monad
            $result instanceof Result    => $result->isOk() && (bool) $result->unwrapOr(true),

            // FilterAdaptor / MagicFilter returned by router — delegate
            $result instanceof FilterAdaptor => $result($update, $context),

            // Anything truthy → pass, falsy → reject
            default                      => (bool) $result,
        };
    }

    public function isPure(): bool
    {
        return false; // State-dependent routers are impure; routers may consult mutable state
    }

    public function important(): bool
    {
        return false;
    }
}
