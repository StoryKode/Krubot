<?php

declare(strict_types=1);

namespace KrubiK\Filters\Builtin;

use KrubiK\Filters\Core\MagicFilter;
use KrubiK\Filters\Base\{
    Filter, FilterAdaptor
};
use KrubiK\Filters\Core\Enums\MagicDNA;

use KrubiK\Filters\Core\FBrain;

use KrubiK\Invocation\{
    ActionArmory, PrimedAction,
    InvocationContext, Result
};
use KrubiK\Filters\Core\Context\ExtraInjects;

/**
 * Class DynamicFilter
 * 
 * Wraps a registered Examiner, Mutation, or Source into a lightweight,
 * reusable FilterAdaptor implementation matching the core execution DNA.
 * 
 * @author DoKtor K.
 * @link https://StoryKo.de/Krubot Global website of Krubot ManifestorEngine.
 * @link https://DevGX.ir/Krubot  Persian website of Krubot ManifestorEngine.
 * @version 0.9.3-RC.9
 * @license MIT
*/
class DynamicFilter extends Filter implements FilterAdaptor
{
    /**
     * Create a new DynamicFilter instance using a private constructor (Factory Pattern).
     *
     * @param string             $key             The unique identifier/key for the underlying action.
     * @param PrimedAction|null  $strikeDirective The compiled strike/action directive or payload.
     * @param MagicDNA           $kind            The execution DNA type (Examination, Mutation, Source).
    */
    private function __construct(
        private readonly string $key,
        private readonly ?PrimedAction $strikeDirective,
        private readonly MagicDNA $kind,
    ) {}

    /**
     * Static factory method to instantiate DynamicFilter safely.
     *
     * @param string             $key             The unique identifier/key for the underlying action.
     * @param PrimedAction|null  $strikeDirective The compiled strike/action directive or payload.
     * @param MagicDNA           $kind            The execution DNA type (Examination, Mutation, Source).
     * 
     * @return self Returns a new instance of DynamicFilter.
    */
    public static function make(
        string $key,
        ?PrimedAction $strikeDirective,
        MagicDNA $kind,
    ): self {
        return new self($key, $strikeDirective, $kind);
    }

    /**
     * Wrap a registered Examiner / Mutation / Source into a lightweight
     * FilterAdaptor implementation using the refactored DynamicFilter class.
     *
     * @param string             $key             The unique identifier/key for the underlying action.
     * @param PrimedAction|null  $strikeDirective The compiled strike/action directive or payload.
     * @param MagicDNA           $kind            The execution DNA type.
     * 
     * @return FilterAdaptor Returns the initialized filter implementation instance.
    */
    public static function wrapAsFilter(
        string $key,
        ?PrimedAction $strikeDirective,
        MagicDNA $kind,
    ): FilterAdaptor {
        return self::make($key, $strikeDirective, $kind);
    }

    /**
     * Invoke the dynamic filter handler based on its structural DNA type.
     *
     * @param mixed $update  The target update/value being filtered.
     * @param array $context Execution context array containing runtime metadata.
     * 
     * @return bool Returns true if the condition/mutation passes, false otherwise.
    */
    public function __invoke(mixed $update, array $context = []): bool|array|Result|FilterAdaptor
    {
        // Resolve optional filter context safely if present
        $filterContext = ($context['__filter_context'] ?? null) instanceof InvocationContext
            ? $context['__filter_context']
            : null;

        $key = $this->key;

        $raw = match ($this->kind) {
            MagicDNA::Examination => ActionArmory::launch(
                $this->strikeDirective,
                InvocationContext::gen(
                    dna: MagicDNA::Examination,
                    value: $update,
                    initialValue: $update,
                    update: $filterContext?->update ?? (is_object($update) ? $update : null),
                    filterContext: $filterContext,
                    runtimeContext: $context,
                    primaryValue: true,
                ),
            ),

            MagicDNA::Mutation => ActionArmory::launch(
                $this->strikeDirective,
                InvocationContext::gen(
                    dna: MagicDNA::Mutation,
                    value: $update,
                    initialValue: $update,
                    update: $filterContext?->update ?? (is_object($update) ? $update : null),
                    filterContext: $filterContext,
                    runtimeContext: $context,
                    primaryValue: true,
                ),
            ),

            MagicDNA::Source => value(static function () use ($key, $update, $context, $filterContext) {
                $sourceCallable = FBrain::recallSource($key);
                if ($sourceCallable === null) {
                    return false;
                }
                return ActionArmory::launch(
                    $sourceCallable,
                    InvocationContext::gen(
                        dna: MagicDNA::Source,
                        value: $update,
                        initialValue: $update,
                        update: $filterContext?->update ?? (is_object($update) ? $update : null),
                        filterContext: $filterContext,
                        runtimeContext: $context,
                        primaryValue: true,
                    ),
                    FBrain::sourceArguments($key),
                );
            }),
        };

        // ═══ RC9 semantics by DNA kind ═══════════════════════════════
        //
        // Examination — boolean terminal:
        //   Examiner sits at the end of the MagicFilterChain and reports the
        //   pass/fail verdict only. Raw scalars/arrays are coerced strictly
        //   to bool: '', '0', 0, null, false, [] → reject;
        //   'x', 1, [1], true → pass.
        //   Result monads and FilterAdaptor are cascaded first, so
        //   Result::ok([...]) preserves injects and Result::err → false.
        //
        // Mutation / Source — transform injectors:
        //   Produce a value that flows downstream. 0 and '0' are valid
        //   numeric transforms → pass (with ['_result' => 0] inject).
        //   null / false / '' mean "nothing was produced" → reject.
        
        if ($this->kind === MagicDNA::Examination) {
            if ($raw instanceof Result || $raw instanceof FilterAdaptor) {
                return Result::resolveToFilterOutcome($raw, $update, $context);
            }
            return (bool) $raw;
        }

        if ($raw === null || $raw === false || $raw === '') {
            return false;
        }

        return Result::resolveToFilterOutcome($raw, $update, $context); /// return true;
    }

    /**
     * Determine whether the underlying action is pure and side-effect free.
     *
     * @return bool True if pure, false otherwise.
    */
    public function isPure(): bool
    {
        return match ($this->kind) {
            MagicDNA::Examination => FBrain::examinerIsPure($this->key),
            MagicDNA::Mutation    => FBrain::mutationIsPure($this->key),
            MagicDNA::Source      => FBrain::sourceIsPure($this->key),
        };
    }
}
