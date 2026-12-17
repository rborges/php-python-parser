<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Internal;

/**
 * An f-string or t-string that is open while its tokens are read.
 *
 * @internal
 */
final class FStringState
{
    /** Reading literal text, as opposed to the code inside `{}`. */
    public bool $inText = true;

    public bool $inFormatSpec = false;

    /** Brackets open since the string started. */
    public int $bracketDepth = 0;

    /** Bracket depth where the innermost replacement field starts, or -1 outside any field. */
    public int $fieldDepth = -1;

    public function __construct(
        public readonly string $quotes,
        public readonly bool $raw,
        public readonly bool $template,
        public readonly int $line,
        public readonly int $column,
    ) {
    }

    public function enterField(): void
    {
        $this->fieldDepth++;
        $this->inText = false;
        $this->inFormatSpec = false;
    }

    public function leaveField(): void
    {
        $this->fieldDepth--;
        $this->inText = true;
        $this->inFormatSpec = false;
    }

    /** Directly inside a replacement field, not inside a bracket opened in it. */
    public function isAtFieldLevel(): bool
    {
        return $this->fieldDepth >= 0 && $this->bracketDepth - 1 === $this->fieldDepth;
    }
}
