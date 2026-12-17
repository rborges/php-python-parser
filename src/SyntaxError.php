<?php

declare(strict_types=1);

namespace RBorges\PythonParser;

use RuntimeException;

/** Invalid Python source. `pythonLine` starts at 1 and `pythonColumn` at 0, in UTF-8 bytes. */
final class SyntaxError extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly int $pythonLine,
        public readonly int $pythonColumn,
    ) {
        parent::__construct(sprintf('%s (line %d, column %d)', $reason, $pythonLine, $pythonColumn));
    }
}
