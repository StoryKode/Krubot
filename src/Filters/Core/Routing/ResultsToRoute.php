<?php

declare(strict_types=1);

namespace KrubiK\Filters\Core\Routing;

use KrubiK\Routing\RouteMeta;

/**
 * Implemented by routing-capable filters or composite logic filters
 * so EpicEngine can inspect and auto-register routes when
 * `krubot.filters.experimental_register_routes_via_filters` is enabled.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
interface ResultsToRoute
{
    /**
     * Return direct route descriptors produced by this atomic filter,
     * or null if this filter does not directly anchor a specific route.
     *
     * @return list<RouteMeta>|null
    */
    public function extractRoutes(): ?array;
}
