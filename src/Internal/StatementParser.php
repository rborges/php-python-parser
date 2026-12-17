<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Internal;

use RBorges\PythonParser\Node\Alias;
use RBorges\PythonParser\Node\AnnAssign;
use RBorges\PythonParser\Node\Assert;
use RBorges\PythonParser\Node\Assign;
use RBorges\PythonParser\Node\Attribute;
use RBorges\PythonParser\Node\AugAssign;
use RBorges\PythonParser\Node\BinaryOperator;
use RBorges\PythonParser\Node\Break_;
use RBorges\PythonParser\Node\Call;
use RBorges\PythonParser\Node\Continue_;
use RBorges\PythonParser\Node\Delete;
use RBorges\PythonParser\Node\Expr;
use RBorges\PythonParser\Node\ExprContext;
use RBorges\PythonParser\Node\ExprStmt;
use RBorges\PythonParser\Node\Global_;
use RBorges\PythonParser\Node\Import;
use RBorges\PythonParser\Node\ImportFrom;
use RBorges\PythonParser\Node\Module;
use RBorges\PythonParser\Node\Name;
use RBorges\PythonParser\Node\Nonlocal;
use RBorges\PythonParser\Node\ParamSpec;
use RBorges\PythonParser\Node\Pass;
use RBorges\PythonParser\Node\Raise;
use RBorges\PythonParser\Node\Return_;
use RBorges\PythonParser\Node\Stmt;
use RBorges\PythonParser\Node\Subscript;
use RBorges\PythonParser\Node\TypeAlias;
use RBorges\PythonParser\Node\TypeParam;
use RBorges\PythonParser\Node\TypeVar;
use RBorges\PythonParser\Node\TypeVarTuple;
use RBorges\PythonParser\Token;
use RBorges\PythonParser\TokenType;

/**
 * Recursive descent over the statement rules of CPython's Grammar/python.gram.
 *
 * @internal
 */
final class StatementParser
{
    private const array AUGMENTED = [
        '+=' => BinaryOperator::Add,
        '-=' => BinaryOperator::Sub,
        '*=' => BinaryOperator::Mult,
        '@=' => BinaryOperator::MatMult,
        '/=' => BinaryOperator::Div,
        '%=' => BinaryOperator::Mod,
        '&=' => BinaryOperator::BitAnd,
        '|=' => BinaryOperator::BitOr,
        '^=' => BinaryOperator::BitXor,
        '<<=' => BinaryOperator::LShift,
        '>>=' => BinaryOperator::RShift,
        '**=' => BinaryOperator::Pow,
        '//=' => BinaryOperator::FloorDiv,
    ];

    private readonly ExpressionParser $expressions;

    public function __construct(private readonly TokenStream $tokens)
    {
        $this->expressions = new ExpressionParser($tokens);
    }

    public function module(): Module
    {
        $body = [];
        while (!$this->tokens->is(TokenType::EndMarker)) {
            array_push($body, ...$this->statement());
        }

        return new Module($body);
    }

    /** @return non-empty-list<Stmt> */
    private function statement(): array
    {
        if ($this->tokens->is(TokenType::Indent)) {
            $this->tokens->fail('unexpected indent');
        }

        return $this->simpleStatements();
    }

    /**
     * The statements of one line, separated by `;`.
     *
     * @return non-empty-list<Stmt>
     */
    private function simpleStatements(): array
    {
        $statements = [];
        do {
            $statements[] = $this->simpleStatement();
        } while ($this->tokens->accept(TokenType::Semi) && !$this->tokens->is(TokenType::Newline));
        $this->tokens->expect(TokenType::Newline);

        return $statements;
    }

    private function simpleStatement(): Stmt
    {
        $start = $this->tokens->current;

        return match ($start->text) {
            'import' => $this->import($start, 0),
            'from' => $this->importFrom($start, 0),
            'return' => $this->return($start),
            'raise' => $this->raise($start),
            'assert' => $this->assert($start),
            'del' => $this->delete($start),
            'global' => new Global_($this->names(), ...$this->tokens->span($start)),
            'nonlocal' => new Nonlocal($this->names(), ...$this->tokens->span($start)),
            'pass' => new Pass(...$this->keyword()),
            'break' => new Break_(...$this->keyword()),
            'continue' => new Continue_(...$this->keyword()),
            'lazy' => $this->lazyImport($start) ?? $this->expressionOrAssignment($start),
            'type' => $this->tokens->nextIsIdentifier() ? $this->typeAlias($start) : $this->expressionOrAssignment($start),
            default => $this->expressionOrAssignment($start),
        };
    }

    /** @return array{int, int, int, int} */
    private function keyword(): array
    {
        return $this->tokens->span($this->tokens->advance());
    }

    private function expressionOrAssignment(Token $start): Stmt
    {
        $expression = $this->yieldOrStarExpressions();
        if ($this->tokens->is(TokenType::Equal)) {
            return $this->assignment($start, $expression);
        }
        if ($this->tokens->is(TokenType::Colon)) {
            return $this->annotatedAssignment($start, $expression);
        }

        $operator = self::AUGMENTED[$this->tokens->current->text] ?? null;
        if ($operator === null) {
            return new ExprStmt($expression, ...$this->tokens->span($start));
        }
        $target = $this->singleTarget($expression, $start);
        $this->tokens->advance();

        return new AugAssign($target, $operator, $this->yieldOrStarExpressions(), ...$this->tokens->span($start));
    }

    private function yieldOrStarExpressions(): Expr
    {
        return $this->tokens->isKeyword('yield') ? $this->expressions->yieldExpression() : $this->expressions->starExpressions();
    }

    private function assignment(Token $start, Expr $value): Assign
    {
        $targets = [];
        $valueStart = $start;
        while ($this->tokens->is(TokenType::Equal)) {
            $targets[] = $this->expressions->asTarget($value, ExprContext::Store, $valueStart);
            $this->tokens->advance();
            $valueStart = $this->tokens->current;
            $value = $this->yieldOrStarExpressions();
        }

        return new Assign($targets, $value, null, ...$this->tokens->span($start));
    }

    private function annotatedAssignment(Token $start, Expr $expression): AnnAssign
    {
        $target = $this->singleTarget($expression, $start);
        if ($this->startsWithTargetInParentheses($target, $start)) {
            $this->tokens->fail('illegal target for annotation', $start);
        }
        $this->tokens->advance();
        $annotation = $this->expressions->expression();
        $value = $this->tokens->accept(TokenType::Equal) ? $this->yieldOrStarExpressions() : null;
        $isSimple = $target instanceof Name && $start->type === TokenType::Name;

        return new AnnAssign($target, $annotation, $value, (int) $isSimple, ...$this->tokens->span($start));
    }

    /** `(a).b: int` is an error in Python: its grammar takes `(a)` as the whole target and does not go back. */
    private function startsWithTargetInParentheses(Expr $target, Token $start): bool
    {
        if ($start->type !== TokenType::Lpar) {
            return false;
        }
        $startsHere = static fn (Expr $node): bool => $node->lineno === $start->line && $node->col_offset === $start->column;
        $first = $target;
        while ($startsHere($first) && ($first instanceof Attribute || $first instanceof Subscript || $first instanceof Call)) {
            $first = $first instanceof Call ? $first->func : $first->value;
        }

        return $first !== $target && !$startsHere($first)
            && ($first instanceof Name || $first instanceof Attribute || $first instanceof Subscript);
    }

    /** `single_target`: the only targets that take an annotation or an operator such as `+=`. */
    private function singleTarget(Expr $expression, Token $start): Expr
    {
        if (!$expression instanceof Name && !$expression instanceof Attribute && !$expression instanceof Subscript) {
            $this->tokens->fail('only a name, an attribute or a subscript can be the target here', $start);
        }

        return $this->expressions->asTarget($expression, ExprContext::Store, $start);
    }

    private function return(Token $start): Return_
    {
        $this->tokens->advance();
        $value = $this->expressions->startsExpression() ? $this->expressions->starExpressions() : null;

        return new Return_($value, ...$this->tokens->span($start));
    }

    private function raise(Token $start): Raise
    {
        $this->tokens->advance();
        if (!$this->expressions->startsExpression()) {
            return new Raise(null, null, ...$this->tokens->span($start));
        }
        $exception = $this->expressions->expression();
        $cause = $this->tokens->acceptKeyword('from') ? $this->expressions->expression() : null;

        return new Raise($exception, $cause, ...$this->tokens->span($start));
    }

    private function assert(Token $start): Assert
    {
        $this->tokens->advance();
        $test = $this->expressions->expression();
        $message = $this->tokens->accept(TokenType::Comma) ? $this->expressions->expression() : null;

        return new Assert($test, $message, ...$this->tokens->span($start));
    }

    private function delete(Token $start): Delete
    {
        $this->tokens->advance();
        $targets = [];
        do {
            $first = $this->tokens->current;
            $targets[] = $this->expressions->asTarget($this->expressions->expression(), ExprContext::Del, $first);
        } while ($this->tokens->accept(TokenType::Comma) && $this->expressions->startsExpression());

        return new Delete($targets, ...$this->tokens->span($start));
    }

    /** @return non-empty-list<string> The names after `global` or `nonlocal`. */
    private function names(): array
    {
        $names = [];
        do {
            $this->tokens->advance();
            $names[] = $this->tokens->expectIdentifier()->text;
        } while ($this->tokens->is(TokenType::Comma));

        return $names;
    }

    /** Null when `lazy` is an ordinary name. */
    private function lazyImport(Token $start): Import|ImportFrom|null
    {
        $next = $this->tokens->next()->text;
        if ($next !== 'import' && $next !== 'from') {
            return null;
        }
        $this->tokens->advance();

        return $next === 'import' ? $this->import($start, 1) : $this->importFrom($start, 1);
    }

    private function import(Token $start, int $isLazy): Import
    {
        $names = [];
        do {
            $this->tokens->advance();
            $first = $this->tokens->current;
            $name = $this->dottedName();
            $names[] = new Alias($name, $this->alternativeName(), ...$this->tokens->span($first));
        } while ($this->tokens->is(TokenType::Comma));

        return new Import($names, $isLazy, ...$this->tokens->span($start));
    }

    private function importFrom(Token $start, int $isLazy): ImportFrom
    {
        $this->tokens->advance();
        $level = 0;
        while ($this->tokens->is(TokenType::Dot) || $this->tokens->is(TokenType::Ellipsis)) {
            $level += strlen($this->tokens->advance()->text);
        }
        $module = $level > 0 && $this->tokens->isKeyword('import') ? null : $this->dottedName();
        if ($isLazy === 1 && $level === 0 && $module === '__future__') {
            $this->tokens->fail('lazy from __future__ import is not allowed', $start);
        }
        $this->tokens->expectKeyword('import');

        return new ImportFrom($module, $this->importedNames(), $level, $isLazy, ...$this->tokens->span($start));
    }

    /** @return non-empty-list<Alias> */
    private function importedNames(): array
    {
        $first = $this->tokens->current;
        if ($this->tokens->accept(TokenType::Star)) {
            return [new Alias('*', null, ...$this->tokens->span($first))];
        }

        $isParenthesized = $this->tokens->accept(TokenType::Lpar);
        $names = [];
        do {
            $name = $this->tokens->expectIdentifier();
            $names[] = new Alias($name->text, $this->alternativeName(), ...$this->tokens->span($name));
        } while ($this->tokens->accept(TokenType::Comma) && !($isParenthesized && $this->tokens->is(TokenType::Rpar)));
        if ($isParenthesized) {
            $this->tokens->expect(TokenType::Rpar);
        }

        return $names;
    }

    private function dottedName(): string
    {
        $name = $this->tokens->expectIdentifier()->text;
        while ($this->tokens->accept(TokenType::Dot)) {
            $name .= '.' . $this->tokens->expectIdentifier()->text;
        }

        return $name;
    }

    /** The name after `as`, if there is one. */
    private function alternativeName(): ?string
    {
        return $this->tokens->acceptKeyword('as') ? $this->tokens->expectIdentifier()->text : null;
    }

    private function typeAlias(Token $start): TypeAlias
    {
        $this->tokens->advance();
        $token = $this->tokens->advance();
        $name = new Name($token->text, ExprContext::Store, ...$this->tokens->span($token));
        $parameters = $this->tokens->is(TokenType::Lsqb) ? $this->typeParameters() : [];
        $this->tokens->expect(TokenType::Equal);

        return new TypeAlias($name, $parameters, $this->expressions->expression(), ...$this->tokens->span($start));
    }

    /** @return non-empty-list<TypeParam> */
    private function typeParameters(): array
    {
        $this->tokens->expect(TokenType::Lsqb);
        $parameters = [];
        do {
            $parameters[] = $this->typeParameter();
        } while ($this->tokens->accept(TokenType::Comma) && !$this->tokens->is(TokenType::Rsqb));
        $this->tokens->expect(TokenType::Rsqb);

        return $parameters;
    }

    private function typeParameter(): TypeParam
    {
        $start = $this->tokens->current;
        if ($this->tokens->accept(TokenType::DoubleStar)) {
            $name = $this->tokens->expectIdentifier()->text;

            return new ParamSpec($name, $this->typeDefault($this->expressions->expression(...)), ...$this->tokens->span($start));
        }
        if ($this->tokens->accept(TokenType::Star)) {
            $name = $this->tokens->expectIdentifier()->text;

            return new TypeVarTuple($name, $this->typeDefault($this->expressions->starExpression(...)), ...$this->tokens->span($start));
        }
        $name = $this->tokens->expectIdentifier()->text;
        $bound = $this->tokens->accept(TokenType::Colon) ? $this->expressions->expression() : null;

        return new TypeVar($name, $bound, $this->typeDefault($this->expressions->expression(...)), ...$this->tokens->span($start));
    }

    /** @param callable(): Expr $value */
    private function typeDefault(callable $value): ?Expr
    {
        return $this->tokens->accept(TokenType::Equal) ? $value() : null;
    }
}
