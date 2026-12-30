<?php

declare(strict_types=1);

namespace KrubiK\Filters\Skills\DpTree\DeepGaze;

use KrubiK\Filters\Base\{
    Filter, FilterAdaptor, FilterSignature
};

/**
 * Exports any Krubot TitanFilter AST into a styled Mermaid.js Flowchart (`flowchart TD`).
 *
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
final class MermaidExporter
{
    /**
     * Render the given filter tree into a complete Mermaid flowchart string.
    */
    public static function export(FilterAdaptor $root, string $direction = 'TD'): string
    {
        $lines   = [sprintf('flowchart %s', $direction)];
        $counter = 0;

        self::buildMermaidNodes($root, $lines, $counter, null, null);

        // Append Krubot TitanFilters visual styling classes
        $lines[] = '    classDef kFilter fill:#1e293b,stroke:#38bdf8,stroke-width:2px,color:#f8fafc;';
        $lines[] = '    classDef kMap fill:#064e3b,stroke:#10b981,stroke-width:2px,color:#ecfdf5;';
        $lines[] = '    classDef kFilterMap fill:#312e81,stroke:#818cf8,stroke-width:2px,color:#eef2ff;';
        $lines[] = '    classDef kInspect fill:#3f3f46,stroke:#a1a1aa,stroke-width:1px,stroke-dasharray: 5 5,color:#f4f4f5;';
        $lines[] = '    classDef kLogic fill:#4c1d95,stroke:#c084fc,stroke-width:2px,color:#faf5ff;';
        $lines[] = '    classDef kFallible fill:#7f1d1d,stroke:#f87171,stroke-width:2px,color:#fef2f2;';

        return implode("\n", $lines);
    }

    /**
     * Recursively traverse the Filter tree and emit Mermaid nodes and edges.
     *
     * @param FilterAdaptor $node
     * @param list<string>    $lines
     * @param int             $counter
     * @param string|null     $parentId
     * @param string|null     $edgeLabel
    */
    private static function buildMermaidNodes(
        FilterAdaptor $node,
        array &$lines,
        int &$counter,
        ?string $parentId,
        ?string $edgeLabel = null,
    ): string {
        $counter++;
        $nodeId = 'N' . $counter;

        if ($node instanceof Filter) {
            $desc      = $node->desc();
            $sig       = $node->signature();
            $kind      = $desc->dna();
            $rawLabel  = $desc->label();
            $children  = $node->children();
        } else {
            $kind     = 'filter';
            $rawLabel = $node::class;
            $sig      = new FilterSignature();
            $children = [];
        }

        $safeLabel = self::escapeMermaid($rawLabel);

        // Append provided types badge if this node injects data into ExtraInjects
        if ($sig->providedTypes !== []) {
            $safeLabel .= '<br/><small>💉 ' . self::escapeMermaid(implode(', ', $sig->providedTypes)) . '</small>';
        }

        // Choose shape and CSS class based on node kind
        [$openShape, $closeShape, $cssClass] = match ($kind) {
            'and', 'or', 'not', 'branch'       => ['{{"', '"}}', 'kLogic'],
            'map'                              => ['(["', '"])', 'kMap'],
            'filter_map'                       => ['[/"', '"/]', 'kFilterMap'],
            'inspect'                          => ['[["', '"]]', 'kInspect'],
            'try', 'try_map', 'try_filter_map' => ['(("', '"))', 'kFallible'],
            default                            => ['["', '"]', 'kFilter'],
        };

        $badge   = strtoupper($kind);
        $lines[] = sprintf('    %s%s<b>%s</b>: %s%s:::%s', $nodeId, $openShape, $badge, $safeLabel, $closeShape, $cssClass);

        if ($parentId !== null) {
            if ($edgeLabel !== null && $edgeLabel !== '') {
                $lines[] = sprintf('    %s -->|%s| %s', $parentId, self::escapeMermaid($edgeLabel), $nodeId);
            } else {
                $lines[] = sprintf('    %s --> %s', $parentId, $nodeId);
            }
        }

        // Render children based on combinator structure
        if ($children !== []) {
            if ($kind === 'and') {
                // Sequential chain visualization for AND combinators
                $prevId = $nodeId;
                foreach ($children as $idx => $child) {
                    $stepEdge = $idx === 0 ? 'start' : 'pass';
                    $prevId   = self::buildMermaidNodes($child, $lines, $counter, $prevId, $stepEdge);
                }
                return $prevId;
            }

            if ($kind === 'or') {
                foreach ($children as $idx => $child) {
                    self::buildMermaidNodes($child, $lines, $counter, $nodeId, 'alt #' . ($idx + 1));
                }
                return $nodeId;
            }

            foreach ($children as $idx => $child) {
                self::buildMermaidNodes($child, $lines, $counter, $nodeId, 'branch #' . ($idx + 1));
            }
        }

        return $nodeId;
    }

    private static function escapeMermaid(string $text): string
    {
        return str_replace(
            ['"', "\n", "\r", '`'],
            ["'", ' ', '', "'"],
            $text
        );
    }
}
