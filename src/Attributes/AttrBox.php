<?php

declare(strict_types=1);

namespace KrubiK\Attributes {

use Attribute;
use BackedEnum;
use UnitEnum;
use Stringable;
use Illuminate\Contracts\Validation\Rule as LegacyRule;
use Illuminate\Contracts\Validation\ValidationRule;


/* ═══════════════════════════════════════════════════════════════════════
   MARKER ATTRIBUTES — Scarecrows. Props for IDE only. HYPER-FAST EMPTY-BRAIN Ed.
   ═══════════════════════════════════════════════════════════════════════ */

    #[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    final class Action {
        public string $name;
        public function __construct(string $name) {}
    }

    #[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    class Access {
        public readonly array $roles;
        public readonly array $userIds;
        public function __construct(string|BackedEnum|UnitEnum|array ...$roles) {}
    }

    #[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    class Block {
        public readonly array $roles;
        public readonly array $userIds;
        public function __construct(string|BackedEnum|UnitEnum|array ...$roles) {}
    }

    #[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    final class AdminIds {
        public readonly array $ids;
        public function __construct(int|string|array ...$adminIds) {}
    }

    #[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
    final class EmFilter {
        public readonly array $descriptors;
        public function __construct(mixed ...$descriptors) {}
    }

    #[Attribute(Attribute::TARGET_METHOD)]
    class Fallback {
        public function __construct() {}
    }

    #[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    final class FallbackOn {
        public readonly array $types;
        public readonly int $priority;
        public function __construct(string|array ...$targetTypes) {}
    }

    #[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    final readonly class ForceJoin {
        public array $channels;
        public ?string $failMessage;
        public function __construct(?string $failMessage = null, ...$channels) {}
    }

    #[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_CLASS_CONSTANT)]
    class Lexicon
    {
        public function __construct(
            public string $entry
        ) {}
    }

    #[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
    class Middleware {
        public array $middlewares;
        public function __construct(string|array $middlewares) {}
    }

    #[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD)]
    class Name {
        public string $name;
        public function __construct(string $name) {}
    }

    #[Attribute(Attribute::TARGET_METHOD)]
    class OnCommand {
        public string $command;
        public function __construct(string $command) {}
    }

    #[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    final class OnInlineQuery {
        public ?string $pattern;
        public function __construct(?string $pattern = null) {}
    }

    #[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    class OnRegEx {
        public string $pattern;
        public function __construct(string $pattern) {}
    }

    #[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    class OnText {
        public string $pattern;
        public function __construct(string $pattern) {}
    }

    #[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    class Receive {
        public readonly string|array $frequency;
        public function __construct(string|array $frequency) {}
    }

    #[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    final class RestrictTo {
        public readonly array $platforms;
        public readonly bool $isWildcard;
        public function __construct(mixed $platformsInput) {}
    }

    #[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
    final class Rule {
        protected array $rules;
        public function __construct(string|array|LegacyRule|ValidationRule ...$rules) {}
    }

    #[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    class RuleSet {
        public readonly string $name;
        public readonly array $rules;
        public function __construct(string $name, string|array|LegacyRule|ValidationRule ...$rules) {}
    }

    #[Attribute(Attribute::TARGET_CLASS | Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    class Validate {
        public readonly array $parameters;
        public readonly array $rules;
        public function __construct(string|array $parameters, string|array|LegacyRule|ValidationRule ...$rules) {}
    }

    #[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    final class When {
        public readonly string $operator;
        public readonly string $rawOperator;
        public readonly string $stateKey;
        public readonly mixed $expectedValue;
        public readonly bool $hasExpectedValue;
        public readonly ?string $failMessage;
        public function __construct(string $stateAndOperator, mixed ...$args) {}
    }

    /* ═══════════════════════════════════════════════════════════════════
        WEBAPP KERNEL — Scarecrows for the WebApps integration layer.
    ═══════════════════════════════════════════════════════════════════ */

    #[Attribute(Attribute::TARGET_CLASS | Attribute::IS_REPEATABLE)]
    class WebApp {
        /** @internal Managed by the Nexus Integrator. */
        public static ?string $systemDefaultAccessPolicy = null;

        public string  $name;
        public ?string $path;
        public array   $methods;
        public ?string $accessPolicy;
        public bool    $autoEnrich;

        public function __construct(
            string  $name,
            ?string $path         = null,
            array   $methods      = ['GET', 'POST'],
            ?string $accessPolicy = null,
            bool    $autoEnrich   = false
        ) {}
    }

    #[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    class WebPage {
        public string  $name;
        public ?string $path;
        public array   $methods;
        public ?string $accessPolicy;
        public bool    $autoEnrich;

        public function __construct(
            string  $name,
            ?string $path         = null,
            array   $methods      = ['GET', 'POST'],
            ?string $accessPolicy = null,
            bool    $autoEnrich   = true
        ) {}
    }

    #[Attribute(Attribute::TARGET_METHOD | Attribute::IS_REPEATABLE)]
    class WebAction {
        public string  $name;
        public ?string $description;
        public array   $methods;
        public ?string $accessPolicy;
        public bool    $autoEnrich;

        public function __construct(
            string|array $nameOrArguments,
            ?string      $description  = null,
            ?array       $methods      = null,
            ?string      $accessPolicy = null,
            ?bool        $autoEnrich   = false
        ) {}
    }

};
