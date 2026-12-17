<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Tests\Unit;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RBorges\PythonParser\Tools\TreeComparator;

/** The comparison with Python is only a proof if it notices a changed tree. */
final class TreeComparatorTest extends TestCase
{
    private const array TREE = ['_type' => 'Name', 'id' => 'a', 'col_offset' => 4];

    public function testSameTree(): void
    {
        self::assertNull(TreeComparator::difference(['body' => [self::TREE]], ['body' => [self::TREE]]));
    }

    /** @param array<string, mixed> $change */
    #[TestWith([['id' => 'b'], '.body.0.id expected "a", actual "b"'])]
    #[TestWith([['col_offset' => 5], '.body.0.col_offset expected 4, actual 5'])]
    #[TestWith([['col_offset' => '4'], '.body.0.col_offset expected 4, actual "4"'])]
    #[TestWith([['ctx' => 'Load'], '.body.0.ctx exists on one side only'])]
    public function testChangedFieldOrPositionIsReported(array $change, string $difference): void
    {
        $actual = ['body' => [$change + self::TREE]];

        self::assertSame($difference, TreeComparator::difference(['body' => [self::TREE]], $actual));
    }
}
