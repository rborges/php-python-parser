<?php

declare(strict_types=1);

namespace RBorges\PythonParser;

use RBorges\PythonParser\Node\Constant;
use RBorges\PythonParser\Node\ConstantType;
use RBorges\PythonParser\Node\Node;
use UnitEnum;

/** Writes a tree as JSON, always with the same text for the same tree. */
final class NodeDumper
{
    public static function dump(Node $node): string
    {
        return json_encode(
            self::toArray($node),
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
            2_000_000,
        );
    }

    /** @return array<string, mixed> */
    public static function toArray(Node $node): array
    {
        $fields = ['_type' => $node->kind()];
        foreach (get_object_vars($node) as $name => $value) {
            $fields[(string) $name] = self::value($value);
        }
        if ($node instanceof Constant) {
            $fields['type'] = $node->type->value;
            $fields['value'] = self::constantValue($node);
            unset($fields['raw']);
        }

        return $fields;
    }

    private static function value(mixed $value): mixed
    {
        return match (true) {
            $value instanceof Node => self::toArray($value),
            $value instanceof UnitEnum => $value->name,
            is_array($value) => array_map(self::value(...), $value),
            default => $value,
        };
    }

    private static function constantValue(Constant $node): mixed
    {
        $value = $node->value;

        return match (true) {
            $node->type === ConstantType::Int && $value === null => $node->raw,
            is_float($value) && is_infinite($value) => 'inf',
            is_string($value) && ($node->type === ConstantType::Bytes || preg_match('//u', $value) !== 1) => ['base64' => base64_encode($value)],
            default => $value,
        };
    }
}
