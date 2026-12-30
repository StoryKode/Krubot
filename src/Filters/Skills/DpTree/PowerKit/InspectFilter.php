<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\DpTree\PowerKit;

use Closure;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor,
    FilterSignature
};
use KrubiK\Introspection\{
    EntityDescription, HandlerDescriptionPort
};
use KrubiK\Invocation\{
    ActionArmory, PrimedAction, Result
};

/**
 * Side-Effect Inspector Filter (`dptree::inspect` equivalent for Krubot TitanFilters).
 *
 * Executes a side-effect closure (e.g., logging, OpenTelemetry tracing, Prometheus metrics,
 * live state auditing) with full dependency injection from `$update` and `ExtraInjects`,
 * without altering the control flow or mutating the dependency map.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class InspectFilter extends Filter
{
    /**
     * Pre-compiled zero-reflection inspector callable.
    */
    private readonly PrimedAction $compiledInspector;

    /**
     * Whether this inspector should also run when preceding filters soft-rejected the chain.
    */
    private readonly bool $runWhenRejected;

    /**
     * @param callable|Closure|string                 $inspector       Side-effect callback
     * @param string|HandlerDescriptionPort|null $description     Optional diagnostic description
     * @param bool                                    $runWhenRejected If true, marks this filter as important()
    */
    private function __construct(
        callable|Closure|string $inspector,
        string|HandlerDescriptionPort|null $description = null,
        bool $runWhenRejected = false,
    ) {
        $this->compiledInspector = ActionArmory::mobilize($inspector);
        $this->runWhenRejected   = $runWhenRejected;

        $this->desc(
            EntityDescription::carnate(
                description: $description,
                defaultLabel: sprintf('inspect (%s)', $this->compiledInspector->label),
                defaultKind: 'inspect',
            )
        )
        ->signature(
            FilterSignature::forgeStamp(
                callable: $this->compiledInspector,
                nodeKind: 'inspect',
            )
        );
    }

    public static function make(
        callable|Closure|string $inspector,
        string|HandlerDescriptionPort|null $description = null,
        bool $runWhenRejected = false,
    ): self {
        return new self($inspector, $description, $runWhenRejected);
    }

    /**
     * Side-effect inspectors are impure by definition so the engine never skips or caches them.
    */
    public function isPure(): bool
    {
        return false;
    }

    public function important(): bool
    {
        return $this->runWhenRejected;
    }

    /**
     * Invoke the inspector callback and unconditionally return `true` to preserve pipeline flow.
     *
     * @param mixed                $update
     * @param array<string, mixed> $context
     * @return bool
    */
    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        $this->compiledInspector->invoke($update, $context);

        return true;
    }
}
