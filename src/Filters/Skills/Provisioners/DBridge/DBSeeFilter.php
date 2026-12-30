<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\Provisioners\DBridge;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Invocation\Result;

/**
 * Canonical AbstractClass / Interface for all SynthesisCore/DBridge TitanFilters.
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
abstract class DBSeeFilter extends Filter
{
    protected readonly string $table;
    protected readonly mixed $whereBuilder;
    protected readonly ?string $connection;

    abstract function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor;

    public function isPure(): bool { return false; }
}
