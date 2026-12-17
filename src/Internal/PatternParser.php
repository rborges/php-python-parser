<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Internal;

use RBorges\PythonParser\Node\Attribute;
use RBorges\PythonParser\Node\BinaryOperator;
use RBorges\PythonParser\Node\BinOp;
use RBorges\PythonParser\Node\Constant;
use RBorges\PythonParser\Node\ConstantType;
use RBorges\PythonParser\Node\Expr;
use RBorges\PythonParser\Node\ExprContext;
use RBorges\PythonParser\Node\MatchAs;
use RBorges\PythonParser\Node\MatchClass;
use RBorges\PythonParser\Node\MatchMapping;
use RBorges\PythonParser\Node\MatchOr;
use RBorges\PythonParser\Node\MatchSequence;
use RBorges\PythonParser\Node\MatchSingleton;
use RBorges\PythonParser\Node\MatchStar;
use RBorges\PythonParser\Node\MatchValue;
use RBorges\PythonParser\Node\Name;
use RBorges\PythonParser\Node\Pattern;
use RBorges\PythonParser\Node\UnaryOp;
use RBorges\PythonParser\Node\UnaryOperator;
use RBorges\PythonParser\TokenType;

/**
 * Recursive descent over the pattern rules of CPython's Grammar/python.gram.
 *
 * @internal
 */
final class PatternParser
{
    private const array SINGLETONS = ['None' => null, 'True' => true, 'False' => false];

    public function __construct(
        private readonly TokenStream $tokens,
        private readonly ExpressionParser $expressions,
    ) {
    }

    /** What comes after `case`: one pattern or a sequence without brackets. */
    public function patterns(): Pattern
    {
        $start = $this->tokens->current;
        $first = $this->starOrPattern();
        if (!$this->tokens->is(TokenType::Comma)) {
            return $first instanceof MatchStar ? $this->tokens->fail('a starred pattern must be in a sequence', $start) : $first;
        }
        $patterns = [$first];
        while ($this->tokens->accept(TokenType::Comma) && !$this->tokens->is(TokenType::Colon) && !$this->tokens->isKeyword('if')) {
            $patterns[] = $this->starOrPattern();
        }

        return new MatchSequence($patterns, ...$this->tokens->span($start));
    }

    private function starOrPattern(): Pattern
    {
        $start = $this->tokens->current;
        if (!$this->tokens->accept(TokenType::Star)) {
            return $this->pattern();
        }
        $name = $this->tokens->expectIdentifier()->text;

        return new MatchStar($name === '_' ? null : $name, ...$this->tokens->span($start));
    }

    private function pattern(): Pattern
    {
        $start = $this->tokens->current;
        $pattern = $this->closedPattern();
        if ($this->tokens->is(TokenType::VBar)) {
            $alternatives = [$pattern];
            while ($this->tokens->accept(TokenType::VBar)) {
                $alternatives[] = $this->closedPattern();
            }
            $pattern = new MatchOr($alternatives, ...$this->tokens->span($start));
        }
        if (!$this->tokens->acceptKeyword('as')) {
            return $pattern;
        }

        return new MatchAs($pattern, $this->captureTarget(), ...$this->tokens->span($start));
    }

    private function captureTarget(): string
    {
        if ($this->tokens->isKeyword('_')) {
            $this->tokens->fail("cannot use '_' as a target");
        }

        return $this->tokens->expectIdentifier()->text;
    }

    private function closedPattern(): Pattern
    {
        $start = $this->tokens->current;
        switch ($start->type) {
            case TokenType::Lpar:
                return $this->parentheses();
            case TokenType::Lsqb:
                $this->tokens->advance();

                return new MatchSequence($this->remainingItems([], TokenType::Rsqb), ...$this->tokens->span($start));
            case TokenType::LBrace:
                return $this->mapping();
            case TokenType::Name:
                if (array_key_exists($start->text, self::SINGLETONS)) {
                    $this->tokens->advance();

                    return new MatchSingleton(self::SINGLETONS[$start->text], ...$this->tokens->span($start));
                }

                return $this->named();
            default:
                return new MatchValue($this->literal(), ...$this->tokens->span($start));
        }
    }

    /** A capture, `_`, a dotted value or a class. */
    private function named(): Pattern
    {
        $start = $this->tokens->current;
        if ($this->tokens->acceptKeyword('_')) {
            return new MatchAs(null, null, ...$this->tokens->span($start));
        }
        $name = $this->dottedName();
        if ($this->tokens->is(TokenType::Lpar)) {
            [$patterns, $attributes, $attributePatterns] = $this->classArguments();

            return new MatchClass($name, $patterns, $attributes, $attributePatterns, ...$this->tokens->span($start));
        }

        return $name instanceof Name
            ? new MatchAs(null, $name->id, ...$this->tokens->span($start))
            : new MatchValue($name, ...$this->tokens->span($start));
    }

    private function dottedName(): Name|Attribute
    {
        $start = $this->tokens->expectIdentifier();
        $name = new Name($start->text, ExprContext::Load, ...$this->tokens->span($start));
        while ($this->tokens->accept(TokenType::Dot)) {
            $attribute = $this->tokens->expectIdentifier()->text;
            $name = new Attribute($name, $attribute, ExprContext::Load, ...$this->tokens->span($start));
        }

        return $name;
    }

    /** @return array{list<Pattern>, list<string>, list<Pattern>} */
    private function classArguments(): array
    {
        $this->tokens->expect(TokenType::Lpar);
        $patterns = $attributes = $attributePatterns = [];
        while (!$this->tokens->is(TokenType::Rpar)) {
            if ($this->tokens->isIdentifier() && $this->tokens->next()->type === TokenType::Equal) {
                $attributes[] = $this->tokens->advance()->text;
                $this->tokens->advance();
                $attributePatterns[] = $this->pattern();
            } elseif ($attributes !== []) {
                $this->tokens->fail('positional patterns follow keyword patterns');
            } else {
                $patterns[] = $this->pattern();
            }
            if (!$this->tokens->accept(TokenType::Comma)) {
                break;
            }
        }
        $this->tokens->expect(TokenType::Rpar);

        return [$patterns, $attributes, $attributePatterns];
    }

    private function parentheses(): Pattern
    {
        $start = $this->tokens->advance();
        if ($this->tokens->accept(TokenType::Rpar)) {
            return new MatchSequence([], ...$this->tokens->span($start));
        }
        $first = $this->starOrPattern();
        if ($this->tokens->accept(TokenType::Comma)) {
            return new MatchSequence($this->remainingItems([$first], TokenType::Rpar), ...$this->tokens->span($start));
        }
        if ($first instanceof MatchStar) {
            $this->tokens->fail('a starred pattern must be in a sequence', $start);
        }
        $this->tokens->expect(TokenType::Rpar);

        return $first;
    }

    /**
     * @param list<Pattern> $items
     * @return list<Pattern>
     */
    private function remainingItems(array $items, TokenType $close): array
    {
        while (!$this->tokens->is($close)) {
            $items[] = $this->starOrPattern();
            if (!$this->tokens->accept(TokenType::Comma)) {
                break;
            }
        }
        $this->tokens->expect($close);

        return $items;
    }

    private function mapping(): MatchMapping
    {
        $start = $this->tokens->advance();
        $keys = $patterns = [];
        $rest = null;
        while ($rest === null && !$this->tokens->is(TokenType::RBrace)) {
            if ($this->tokens->accept(TokenType::DoubleStar)) {
                $rest = $this->captureTarget();
            } else {
                $keys[] = $this->mappingKey();
                $this->tokens->expect(TokenType::Colon);
                $patterns[] = $this->pattern();
            }
            if (!$this->tokens->accept(TokenType::Comma)) {
                break;
            }
        }
        $this->tokens->expect(TokenType::RBrace);

        return new MatchMapping($keys, $patterns, $rest, ...$this->tokens->span($start));
    }

    private function mappingKey(): Expr
    {
        $start = $this->tokens->current;
        if ($start->type !== TokenType::Name) {
            return $this->literal();
        }
        if (array_key_exists($start->text, self::SINGLETONS)) {
            $this->tokens->advance();
            $value = self::SINGLETONS[$start->text];

            return Literal::constant($value === null ? ConstantType::None : ConstantType::Bool, $value, $start, $start);
        }
        $name = $this->dottedName();

        return $name instanceof Attribute ? $name : $this->tokens->fail('a mapping key must be a literal or a dotted name', $start);
    }

    /** A string or a number, possibly with a sign or complex, such as `-1 + 2j`. */
    private function literal(): Expr
    {
        $start = $this->tokens->current;
        if (in_array($start->type, [TokenType::String, TokenType::FStringStart, TokenType::TStringStart], true)) {
            return $this->expressions->strings();
        }

        $sign = match ($start->type) {
            TokenType::Minus => UnaryOperator::USub,
            TokenType::Plus => UnaryOperator::UAdd,
            default => null,
        };
        if ($sign !== null) {
            $this->tokens->advance();
        }
        $number = $this->number();
        $left = $sign === null ? $number : new UnaryOp($sign, $number, ...$this->tokens->span($start));
        $operator = match ($this->tokens->current->type) {
            TokenType::Plus => BinaryOperator::Add,
            TokenType::Minus => BinaryOperator::Sub,
            default => null,
        };
        if ($operator === null) {
            return $left;
        }
        if ($number->type === ConstantType::Complex) {
            $this->tokens->fail('real number required in complex literal', $start);
        }
        $this->tokens->advance();
        $imaginary = $this->number();
        if ($imaginary->type !== ConstantType::Complex) {
            $this->tokens->fail('imaginary number required in complex literal', $start);
        }

        return new BinOp($left, $operator, $imaginary, ...$this->tokens->span($start));
    }

    private function number(): Constant
    {
        return Literal::number($this->tokens->expect(TokenType::Number));
    }
}
