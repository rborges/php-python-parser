<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Internal;

use RBorges\PythonParser\Node\AsyncFor;
use RBorges\PythonParser\Node\AsyncFunctionDef;
use RBorges\PythonParser\Node\AsyncWith;
use RBorges\PythonParser\Node\ClassDef;
use RBorges\PythonParser\Node\ExceptHandler;
use RBorges\PythonParser\Node\Expr;
use RBorges\PythonParser\Node\For_;
use RBorges\PythonParser\Node\FunctionDef;
use RBorges\PythonParser\Node\If_;
use RBorges\PythonParser\Node\Match_;
use RBorges\PythonParser\Node\MatchCase;
use RBorges\PythonParser\Node\Module;
use RBorges\PythonParser\Node\Starred;
use RBorges\PythonParser\Node\Stmt;
use RBorges\PythonParser\Node\Try_;
use RBorges\PythonParser\Node\TryStar;
use RBorges\PythonParser\Node\Tuple;
use RBorges\PythonParser\Node\TypeParam;
use RBorges\PythonParser\Node\While_;
use RBorges\PythonParser\Node\With;
use RBorges\PythonParser\Node\WithItem;
use RBorges\PythonParser\SyntaxError;
use RBorges\PythonParser\Token;
use RBorges\PythonParser\TokenType;

/**
 * Recursive descent over the file, the blocks and the compound statements of CPython's Grammar/python.gram.
 *
 * @internal
 */
final class StatementParser
{
    private readonly ExpressionParser $expressions;

    private readonly SimpleStatementParser $simple;

    private readonly PatternParser $patterns;

    /** @var list<SyntaxError> Errors found in tolerant mode. */
    public array $errors = [];

    public function __construct(private readonly TokenStream $tokens, private readonly bool $isTolerant = false)
    {
        $this->expressions = new ExpressionParser($tokens);
        $this->simple = new SimpleStatementParser($tokens, $this->expressions);
        $this->patterns = new PatternParser($tokens, $this->expressions);
    }

    public function module(): Module
    {
        $body = [];
        while (!$this->tokens->is(TokenType::EndMarker)) {
            array_push($body, ...$this->statementOrError());
        }

        return new Module($body);
    }

    /** @return list<Stmt> In tolerant mode, none when the statement has an error. */
    private function statementOrError(): array
    {
        if (!$this->isTolerant) {
            return $this->statement();
        }

        $position = $this->tokens->position();
        try {
            return $this->statement();
        } catch (SyntaxError $error) {
            $this->errors[] = $error;
            $this->expressions->reset();
            $this->tokens->skipStatement($position);

            return [];
        }
    }

    /** @return non-empty-list<Stmt> One compound statement, or the simple statements of one line. */
    private function statement(): array
    {
        $start = $this->tokens->current;
        $compound = match ($start->text) {
            'def' => $this->function($start, []),
            'class' => $this->class($start, []),
            '@' => $this->decorated(),
            'if' => $this->if($start),
            'for' => $this->for($start),
            'while' => $this->while($start),
            'with' => $this->with($start),
            'try' => $this->try($start),
            'async' => $this->async($start),
            'match' => $this->tokens->lineOpensBlock() ? $this->match($start) : null,
            default => null,
        };
        if ($compound !== null) {
            return [$compound];
        }
        if ($start->type === TokenType::Indent) {
            $this->tokens->fail('unexpected indent');
        }

        return $this->simple->statements();
    }

    /** @return list<Stmt> Empty only in tolerant mode, when every statement has an error. */
    private function block(): array
    {
        $this->tokens->expect(TokenType::Colon);
        if (!$this->tokens->accept(TokenType::Newline)) {
            return $this->simple->statements();
        }
        if (!$this->tokens->accept(TokenType::Indent)) {
            $this->tokens->fail('expected an indented block');
        }

        $body = [];
        while (!$this->tokens->accept(TokenType::Dedent)) {
            array_push($body, ...$this->statementOrError());
        }

        return $body;
    }

    /** @return list<Stmt> */
    private function optionalBlock(string $keyword): array
    {
        return $this->tokens->acceptKeyword($keyword) ? $this->block() : [];
    }

    private function decorated(): Stmt
    {
        $decorators = [];
        while ($this->tokens->accept(TokenType::At)) {
            $decorators[] = $this->expressions->namedExpression();
            $this->tokens->expect(TokenType::Newline);
        }

        $start = $this->tokens->current;

        return match ($start->text) {
            'class' => $this->class($start, $decorators),
            'def' => $this->function($start, $decorators),
            'async' => $this->async($start, $decorators),
            default => $this->tokens->fail('expected a function or a class after the decorators'),
        };
    }

    /** @param list<Expr> $decorators */
    private function async(Token $start, array $decorators = []): Stmt
    {
        $this->tokens->advance();
        $keyword = $this->tokens->current->text;

        return match (true) {
            $keyword === 'def' => $this->function($start, $decorators),
            $keyword === 'for' && $decorators === [] => $this->for($start),
            $keyword === 'with' && $decorators === [] => $this->with($start),
            default => $this->tokens->fail(),
        };
    }

    /** @param list<Expr> $decorators */
    private function function(Token $start, array $decorators): FunctionDef|AsyncFunctionDef
    {
        $this->tokens->expectKeyword('def');
        $name = $this->tokens->expectIdentifier()->text;
        $typeParameters = $this->typeParameters();
        $this->tokens->expect(TokenType::Lpar);
        $parameters = $this->expressions->parameters(TokenType::Rpar, true);
        $this->tokens->expect(TokenType::Rpar);
        $returns = $this->tokens->accept(TokenType::RArrow) ? $this->expressions->expression() : null;
        $body = $this->block();
        $class = $start->text === 'async' ? AsyncFunctionDef::class : FunctionDef::class;

        return new $class($name, $parameters, $body, $decorators, $returns, null, $typeParameters, ...$this->tokens->span($start));
    }

    /** @param list<Expr> $decorators */
    private function class(Token $start, array $decorators): ClassDef
    {
        $this->tokens->advance();
        $name = $this->tokens->expectIdentifier()->text;
        $typeParameters = $this->typeParameters();
        [$bases, $keywords] = $this->tokens->is(TokenType::Lpar) ? $this->expressions->callArguments(allowsGenerator: false) : [[], []];

        return new ClassDef($name, $bases, $keywords, $this->block(), $decorators, $typeParameters, ...$this->tokens->span($start));
    }

    /** @return list<TypeParam> */
    private function typeParameters(): array
    {
        return $this->tokens->is(TokenType::Lsqb) ? $this->simple->typeParameters() : [];
    }

    /** An `elif` is an `if` alone in the `else` of the one before. */
    private function if(Token $start): If_
    {
        $this->tokens->advance();
        $test = $this->expressions->namedExpression();
        $body = $this->block();
        $else = $this->tokens->isKeyword('elif') ? [$this->if($this->tokens->current)] : $this->optionalBlock('else');

        return new If_($test, $body, $else, ...$this->tokens->span($start));
    }

    private function while(Token $start): While_
    {
        $this->tokens->advance();
        $test = $this->expressions->namedExpression();

        return new While_($test, $this->block(), $this->optionalBlock('else'), ...$this->tokens->span($start));
    }

    private function for(Token $start): For_|AsyncFor
    {
        $this->tokens->expectKeyword('for');
        $target = $this->expressions->starTargets();
        $this->tokens->expectKeyword('in');
        $iterable = $this->expressions->starExpressions();
        $body = $this->block();
        $else = $this->optionalBlock('else');
        $class = $start->text === 'async' ? AsyncFor::class : For_::class;

        return new $class($target, $iterable, $body, $else, null, ...$this->tokens->span($start));
    }

    private function with(Token $start): With|AsyncWith
    {
        $this->tokens->expectKeyword('with');
        $items = $this->withItems();
        $body = $this->block();
        $class = $start->text === 'async' ? AsyncWith::class : With::class;

        return new $class($items, $body, null, ...$this->tokens->span($start));
    }

    /** @return non-empty-list<WithItem> */
    private function withItems(): array
    {
        $open = $this->tokens->current;
        $isParenthesized = $open->type === TokenType::Lpar;
        if ($isParenthesized && $this->tokens->parenthesesContain('as')) {
            $this->tokens->advance();
            $items = [];
            do {
                $items[] = $this->withItem();
            } while ($this->tokens->accept(TokenType::Comma) && !$this->tokens->is(TokenType::Rpar));
            $this->tokens->expect(TokenType::Rpar);

            return $items;
        }

        $isTuple = $isParenthesized && $this->tokens->parenthesesContain(':=');
        $items = [];
        do {
            $items[] = $this->withItem();
        } while ($this->tokens->accept(TokenType::Comma));

        return count($items) === 1 && !$isTuple ? $this->itemsInParentheses($items[0], $open) : $items;
    }

    private function withItem(): WithItem
    {
        $context = $this->expressions->expression();

        return new WithItem($context, $this->tokens->acceptKeyword('as') ? $this->expressions->starTarget() : null);
    }

    /**
     * In `with (a, b):` there are two items, not one tuple, unless what is inside could only be a tuple.
     *
     * @return non-empty-list<WithItem>
     */
    private function itemsInParentheses(WithItem $item, Token $open): array
    {
        $tuple = $item->context_expr;
        if (
            $item->optional_vars !== null || !$tuple instanceof Tuple || $tuple->elts === []
            || $tuple->lineno !== $open->line || $tuple->col_offset !== $open->column
        ) {
            return [$item];
        }

        $items = [];
        foreach ($tuple->elts as $element) {
            if ($element instanceof Starred) {
                return [$item];
            }
            $items[] = new WithItem($element, null);
        }

        return $items;
    }

    private function try(Token $start): Try_|TryStar
    {
        $this->tokens->advance();
        $body = $this->block();
        $handlers = [];
        $isStar = false;
        while ($this->tokens->isKeyword('except')) {
            $hasStar = $this->tokens->next()->type === TokenType::Star;
            if ($handlers !== [] && $hasStar !== $isStar) {
                $this->tokens->fail("cannot have both 'except' and 'except*' on the same 'try'");
            }
            $isStar = $hasStar;
            $handlers[] = $this->exceptHandler($isStar);
        }
        $else = $handlers === [] ? [] : $this->optionalBlock('else');
        if ($handlers === [] && !$this->tokens->isKeyword('finally')) {
            $this->tokens->fail("expected 'except' or 'finally' block");
        }
        $finally = $this->optionalBlock('finally');
        $class = $isStar ? TryStar::class : Try_::class;

        return new $class($body, $handlers, $else, $finally, ...$this->tokens->span($start));
    }

    private function exceptHandler(bool $isStar): ExceptHandler
    {
        $start = $this->tokens->advance();
        if ($isStar) {
            $this->tokens->advance();
        }

        $type = $name = null;
        if ($isStar || !$this->tokens->is(TokenType::Colon)) {
            $first = $this->tokens->current;
            $type = $this->expressions->expression();
            if ($this->tokens->is(TokenType::Comma)) {
                $type = $this->expressions->remainingExpressions($first, $type);
            } elseif ($this->tokens->acceptKeyword('as')) {
                $name = $this->tokens->expectIdentifier()->text;
            }
        }

        return new ExceptHandler($type, $name, $this->block(), ...$this->tokens->span($start));
    }

    private function match(Token $start): Match_
    {
        $this->tokens->advance();
        $subject = $this->expressions->matchSubject();
        $this->tokens->expect(TokenType::Colon);
        $this->tokens->expect(TokenType::Newline);
        $this->tokens->expect(TokenType::Indent);
        $cases = [];
        do {
            $this->tokens->expectKeyword('case');
            $pattern = $this->patterns->patterns();
            $guard = $this->tokens->acceptKeyword('if') ? $this->expressions->namedExpression() : null;
            $cases[] = new MatchCase($pattern, $guard, $this->block());
        } while (!$this->tokens->accept(TokenType::Dedent));

        return new Match_($subject, $cases, ...$this->tokens->span($start));
    }
}
