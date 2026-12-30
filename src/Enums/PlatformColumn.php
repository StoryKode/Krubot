<?php

declare(strict_types=1);

namespace KrubiK\Enums;

use BackedEnum;
use InvalidArgumentException;
use JsonSerializable;

/**
 * Multiverse Database Column Type Registry.
 *
 * Designed with Ultra-DX architecture for seamless fluent invocation and high static-analysis precision.
 * 
 * @method static self Chat()
 * @method static self Sender()
*/
enum PlatformColumn: string implements JsonSerializable
{
    case Chat   = 'chat';
    case Sender = 'sender';

    /**
     * Fluent dynamic static factory for rapid and elegant instantiation.
     * e.g., PlatformColumn::Chat() or PlatformColumn::Sender()
     *
     * @param string $name
     * @param array<mixed> $arguments
     * @return self
     *
     * @throws InvalidArgumentException
     */
    public static function __callStatic(string $name, array $arguments): self
    {
        return self::tryFrom(strtolower($name))
            ?? throw new InvalidArgumentException("Multiverse Connection Error:: Undefined case or alias [{$name}] on PlatformColumn.");
    }

    /**
     * Resolves strings, aliases, abbreviations, or raw enums into a pure PascalCased instance.
     *
     * @param self|BackedEnum|string|null $target
     * @return self
     *
     * @throws InvalidArgumentException
     */
    public static function resolve(self|BackedEnum|string|null $target): self
    {
        if ($target instanceof self) {
            return $target;
        }

        if ($target instanceof BackedEnum) {
            $target = (string) $target->value;
        }

        if (empty($target)) {
            throw new InvalidArgumentException("Multiverse Connection Error:: Column identifier cannot be null or empty.");
        }

        return match (strtolower(trim((string) $target))) {
            'chat', 'chat_id', 'cid', 'c_id', 'c'                   => self::Chat,
            'sender', 'user', 'uid', 'u_id', 'user_id', 'u', 's'    => self::Sender,
            default => self::tryFrom(strtolower((string) $target))
                ?? throw new InvalidArgumentException("Multiverse Connection Error:: Unrecognized column signature [{$target}]."),
        };
    }

    /**
     * Safe resolver returning null instead of throwing an exception.
     *
     * @param self|BackedEnum|string|null $target
     * @return self|null
     */
    public static function tryResolve(self|BackedEnum|string|null $target): ?self
    {
        try {
            return self::resolve($target);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Check if the instance points to a physical chat identifier.
     */
    public function isChat(): bool
    {
        return $this === self::Chat;
    }

    /**
     * Check if the instance points to a physical sender identifier.
     */
    public function isSender(): bool
    {
        return $this === self::Sender;
    }

    /**
     * Check if the column acts as a primary platform identifier (Chat or Sender).
     */
    public function isIdentifier(): bool
    {
        return $this === self::Chat || $this === self::Sender;
    }

    /**
     * Expose list of raw values for migrations or validations.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Expose list of case keys.
     *
     * @return array<int, string>
     */
    public static function names(): array
    {
        return array_column(self::cases(), 'name');
    }

    /**
     * Json serialization bridge.
     */
    public function jsonSerialize(): string
    {
        return $this->value;
    }
}
