<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Internal;

use RBorges\PythonParser\Lexer;
use RBorges\PythonParser\Node\Arg;
use RBorges\PythonParser\Node\Arguments;
use RBorges\PythonParser\Node\Attribute;
use RBorges\PythonParser\Node\Await;
use RBorges\PythonParser\Node\BinaryOperator;
use RBorges\PythonParser\Node\BinOp;
use RBorges\PythonParser\Node\BoolOp;
use RBorges\PythonParser\Node\BoolOperator;
use RBorges\PythonParser\Node\Call;
use RBorges\PythonParser\Node\Compare;
use RBorges\PythonParser\Node\ComparisonOperator;
use RBorges\PythonParser\Node\Comprehension;
use RBorges\PythonParser\Node\ConstantType;
use RBorges\PythonParser\Node\Dict;
use RBorges\PythonParser\Node\DictComp;
use RBorges\PythonParser\Node\Expr;
use RBorges\PythonParser\Node\ExprContext;
use RBorges\PythonParser\Node\GeneratorExp;
use RBorges\PythonParser\Node\IfExp;
use RBorges\PythonParser\Node\Keyword;
use RBorges\PythonParser\Node\Lambda;
use RBorges\PythonParser\Node\List_;
use RBorges\PythonParser\Node\ListComp;
use RBorges\PythonParser\Node\Name;
use RBorges\PythonParser\Node\NamedExpr;
use RBorges\PythonParser\Node\Set;
use RBorges\PythonParser\Node\SetComp;
use RBorges\PythonParser\Node\Slice;
use RBorges\PythonParser\Node\Starred;
use RBorges\PythonParser\Node\Subscript;
use RBorges\PythonParser\Node\Tuple;
use RBorges\PythonParser\Node\UnaryOp;
use RBorges\PythonParser\Node\UnaryOperator;
use RBorges\PythonParser\Node\Yield_;
use RBorges\PythonParser\Node\YieldFrom;
use RBorges\PythonParser\SyntaxError;
use RBorges\PythonParser\Token;
use RBorges\PythonParser\TokenType;

/**
 * Recursive descent over the expression rules of CPython's Grammar/python.gram.
 *
 * @internal
 */
final class ExpressionParser
{
    private const int MAX_DEPTH = 1000;

    /** Precedence and operator of the left-associative binary operators. */
    private const array BINARY = [
        '|' => [1, BinaryOperator::BitOr],
        '^' => [2, BinaryOperator::BitXor],
        '&' => [3, BinaryOperator::BitAnd],
        '<<' => [4, BinaryOperator::LShift],
        '>>' => [4, BinaryOperator::RShift],
        '+' => [5, BinaryOperator::Add],
        '-' => [5, BinaryOperator::Sub],
        '*' => [6, BinaryOperator::Mult],
        '/' => [6, BinaryOperator::Div],
        '//' => [6, BinaryOperator::FloorDiv],
        '%' => [6, BinaryOperator::Mod],
        '@' => [6, BinaryOperator::MatMult],
    ];

    private const array COMPARISON = [
        '==' => ComparisonOperator::Eq,
        '!=' => ComparisonOperator::NotEq,
        '<' => ComparisonOperator::Lt,
        '<=' => ComparisonOperator::LtE,
        '>' => ComparisonOperator::Gt,
        '>=' => ComparisonOperator::GtE,
        'in' => ComparisonOperator::In,
    ];

    private int $depth = 0;

    public function __construct(private readonly TokenStream $tokens)
    {
    }

    /**
     * Parses source that is one expression, like `ast.parse(code, mode="eval")`.
     *
     * @throws SyntaxError
     */
    public static function parse(string $code): Expr
    {
        $tokens = new TokenStream(Lexer::tokenize($code), $code);
        $parser = new self($tokens);
        $expression = $parser->tupleOf($parser->expression(...));
        $tokens->accept(TokenType::Newline);
        $tokens->expect(TokenType::EndMarker);

        return $expression;
    }

    /** The tuple of `except a, b:`, from its first comma on. */
    public function remainingExpressions(Token $start, Expr $first): Tuple
    {
        return $this->tupleFrom($start, $first, $this->expression(...));
    }

    /** `star_expressions`: the same, also with `*iterable` items. */
    public function starExpressions(): Expr
    {
        return $this->tupleOf($this->starExpression(...));
    }

    /** @param callable(): Expr $item */
    private function tupleOf(callable $item): Expr
    {
        $start = $this->tokens->current;
        $first = $item();

        return $this->tokens->is(TokenType::Comma) ? $this->tupleFrom($start, $first, $item) : $first;
    }

    /**
     * A tuple without parentheses, from its first comma on.
     *
     * @param callable(): Expr $item
     */
    private function tupleFrom(Token $start, Expr $first, callable $item): Tuple
    {
        $items = [$first];
        while ($this->tokens->accept(TokenType::Comma) && $this->startsExpression()) {
            $items[] = $item();
        }

        return new Tuple($items, ExprContext::Load, ...$this->tokens->span($start));
    }

    public function starExpression(): Expr
    {
        return $this->tokens->is(TokenType::Star) ? $this->starred($this->bitwiseOr(...)) : $this->expression();
    }

    /** @param callable(): Expr $value */
    private function starred(callable $value): Starred
    {
        $start = $this->tokens->expect(TokenType::Star);

        return new Starred($value(), ExprContext::Load, ...$this->tokens->span($start));
    }

    public function expression(): Expr
    {
        $this->enter();
        $start = $this->tokens->current;
        if ($this->tokens->isKeyword('lambda')) {
            $expression = $this->lambda();
        } else {
            $expression = $this->disjunction();
            if ($this->tokens->acceptKeyword('if')) {
                $test = $this->disjunction();
                $this->tokens->expectKeyword('else');
                $expression = new IfExp($test, $expression, $this->expression(), ...$this->tokens->span($start));
            }
        }
        $this->depth--;

        return $expression;
    }

    public function namedExpression(): Expr
    {
        if ($this->startsAssignmentExpression()) {
            $name = $this->tokens->advance();
            $target = new Name($name->text, ExprContext::Store, ...$this->tokens->span($name));
            $this->tokens->advance();

            return new NamedExpr($target, $this->expression(), ...$this->tokens->span($name));
        }

        $expression = $this->expression();
        if ($this->tokens->is(TokenType::ColonEqual)) {
            $this->tokens->fail('cannot use assignment expressions with this target');
        }

        return $expression;
    }

    /** `subject_expr`: what a `match` looks at, possibly a tuple without parentheses. */
    public function matchSubject(): Expr
    {
        $start = $this->tokens->current;
        $subject = $this->starNamedExpression();
        if ($this->tokens->is(TokenType::Comma)) {
            return $this->tupleFrom($start, $subject, $this->starNamedExpression(...));
        }

        return $subject instanceof Starred ? $this->tokens->fail('cannot use starred expression here', $start) : $subject;
    }

    private function startsAssignmentExpression(): bool
    {
        return $this->tokens->isIdentifier() && $this->tokens->next()->type === TokenType::ColonEqual;
    }

    private function starNamedExpression(): Expr
    {
        return $this->tokens->is(TokenType::Star) ? $this->starred($this->bitwiseOr(...)) : $this->namedExpression();
    }

    /** `annotated_rhs`: what an assignment or a replacement field takes as value. */
    public function yieldOrStarExpressions(): Expr
    {
        return $this->tokens->isKeyword('yield') ? $this->yieldExpression() : $this->starExpressions();
    }

    private function yieldExpression(): Expr
    {
        $start = $this->tokens->current;
        $this->tokens->expectKeyword('yield');
        if ($this->tokens->acceptKeyword('from')) {
            return new YieldFrom($this->expression(), ...$this->tokens->span($start));
        }
        $value = $this->startsExpression() ? $this->starExpressions() : null;

        return new Yield_($value, ...$this->tokens->span($start));
    }

    private function disjunction(): Expr
    {
        return $this->boolean('or', BoolOperator::Or, $this->conjunction(...));
    }

    private function conjunction(): Expr
    {
        return $this->boolean('and', BoolOperator::And, $this->inversion(...));
    }

    /** @param callable(): Expr $operand */
    private function boolean(string $keyword, BoolOperator $operator, callable $operand): Expr
    {
        $start = $this->tokens->current;
        $first = $operand();
        if (!$this->tokens->isKeyword($keyword)) {
            return $first;
        }

        $values = [$first];
        while ($this->tokens->acceptKeyword($keyword)) {
            $values[] = $operand();
        }

        return new BoolOp($operator, $values, ...$this->tokens->span($start));
    }

    private function inversion(): Expr
    {
        $start = $this->tokens->current;
        if (!$this->tokens->acceptKeyword('not')) {
            return $this->comparison();
        }

        $this->enter();
        $operand = $this->inversion();
        $this->depth--;

        return new UnaryOp(UnaryOperator::Not, $operand, ...$this->tokens->span($start));
    }

    private function comparison(): Expr
    {
        $start = $this->tokens->current;
        $left = $this->bitwiseOr();
        $operators = $comparators = [];
        while (($operator = $this->comparisonOperator()) !== null) {
            $operators[] = $operator;
            $comparators[] = $this->bitwiseOr();
        }

        return $operators === [] ? $left : new Compare($left, $operators, $comparators, ...$this->tokens->span($start));
    }

    private function comparisonOperator(): ?ComparisonOperator
    {
        $text = $this->tokens->current->text;
        $operator = self::COMPARISON[$text] ?? null;
        if ($operator !== null) {
            $this->tokens->advance();

            return $operator;
        }
        if ($text === 'is') {
            $this->tokens->advance();

            return $this->tokens->acceptKeyword('not') ? ComparisonOperator::IsNot : ComparisonOperator::Is;
        }
        if ($text === 'not' && $this->tokens->next()->text === 'in') {
            $this->tokens->advance();
            $this->tokens->advance();

            return ComparisonOperator::NotIn;
        }

        return null;
    }

    private function bitwiseOr(): Expr
    {
        return $this->binary(1);
    }

    private function binary(int $minimum): Expr
    {
        $start = $this->tokens->current;
        $left = $this->factor();
        while (true) {
            [$precedence, $operator] = self::BINARY[$this->tokens->current->text] ?? [0, null];
            if ($operator === null || $precedence < $minimum) {
                return $left;
            }
            $this->tokens->advance();
            $left = new BinOp($left, $operator, $this->binary($precedence + 1), ...$this->tokens->span($start));
        }
    }

    private function factor(): Expr
    {
        $start = $this->tokens->current;
        $operator = match ($start->text) {
            '-' => UnaryOperator::USub,
            '+' => UnaryOperator::UAdd,
            '~' => UnaryOperator::Invert,
            default => null,
        };
        if ($operator !== null) {
            $this->tokens->advance();

            return new UnaryOp($operator, $this->nestedFactor(), ...$this->tokens->span($start));
        }

        $base = $this->tokens->acceptKeyword('await')
            ? new Await($this->primary(), ...$this->tokens->span($start))
            : $this->primary();
        if (!$this->tokens->accept(TokenType::DoubleStar)) {
            return $base;
        }

        return new BinOp($base, BinaryOperator::Pow, $this->nestedFactor(), ...$this->tokens->span($start));
    }

    private function nestedFactor(): Expr
    {
        $this->enter();
        $factor = $this->factor();
        $this->depth--;

        return $factor;
    }

    private function primary(): Expr
    {
        $start = $this->tokens->current;
        $primary = $this->atom();
        while (true) {
            switch ($this->tokens->current->type) {
                case TokenType::Dot:
                    $this->tokens->advance();
                    $name = $this->tokens->expectIdentifier()->text;
                    $primary = new Attribute($primary, $name, ExprContext::Load, ...$this->tokens->span($start));
                    break;
                case TokenType::Lpar:
                    [$arguments, $keywords] = $this->callArguments();
                    $primary = new Call($primary, $arguments, $keywords, ...$this->tokens->span($start));
                    break;
                case TokenType::Lsqb:
                    $this->tokens->advance();
                    $slices = $this->slices();
                    $this->tokens->expect(TokenType::Rsqb);
                    $primary = new Subscript($primary, $slices, ExprContext::Load, ...$this->tokens->span($start));
                    break;
                default:
                    return $primary;
            }
        }
    }

    /**
     * The arguments of a call or the bases and keywords of a class, with the parentheses.
     * Only a call takes a generator without its own parentheses.
     *
     * @return array{list<Expr>, list<Keyword>}
     */
    public function callArguments(bool $allowsGenerator = true): array
    {
        $open = $this->tokens->expect(TokenType::Lpar);
        $arguments = $keywords = [];
        $afterDoubleStar = false;

        while (!$this->tokens->is(TokenType::Rpar)) {
            $start = $this->tokens->current;
            if ($this->tokens->accept(TokenType::DoubleStar)) {
                $keywords[] = new Keyword(null, $this->expression(), ...$this->tokens->span($start));
                $afterDoubleStar = true;
            } elseif ($this->tokens->isIdentifier() && $this->tokens->next()->type === TokenType::Equal) {
                $this->tokens->advance();
                $this->tokens->advance();
                $keywords[] = new Keyword($start->text, $this->expression(), ...$this->tokens->span($start));
            } else {
                $isStarred = $start->type === TokenType::Star;
                if ($afterDoubleStar || ($keywords !== [] && !$isStarred)) {
                    $this->tokens->fail('positional argument follows keyword argument');
                }
                $argument = $isStarred ? $this->starred($this->expression(...)) : $this->namedExpression();
                if ($this->startsComprehension()) {
                    if (!$allowsGenerator || $arguments !== [] || $keywords !== []) {
                        $this->tokens->fail('Generator expression must be parenthesized', $start);
                    }
                    $generators = $this->generators();
                    $this->tokens->expect(TokenType::Rpar);

                    return [[new GeneratorExp($argument, $generators, ...$this->tokens->span($open))], []];
                }
                $arguments[] = $argument;
            }
            if (!$this->tokens->accept(TokenType::Comma)) {
                break;
            }
        }
        $this->tokens->expect(TokenType::Rpar);

        return [$arguments, $keywords];
    }

    private function slices(): Expr
    {
        $start = $this->tokens->current;
        $first = $this->slice();
        if (!$this->tokens->is(TokenType::Comma) && !$first instanceof Starred) {
            return $first;
        }

        $items = [$first];
        while ($this->tokens->accept(TokenType::Comma) && !$this->tokens->is(TokenType::Rsqb)) {
            $items[] = $this->slice();
        }

        return new Tuple($items, ExprContext::Load, ...$this->tokens->span($start));
    }

    private function slice(): Expr
    {
        if ($this->tokens->is(TokenType::Star)) {
            return $this->starred($this->expression(...));
        }

        $start = $this->tokens->current;
        $lower = null;
        if (!$this->tokens->is(TokenType::Colon)) {
            $isAssignment = $this->startsAssignmentExpression();
            $lower = $this->namedExpression();
            if ($isAssignment || !$this->tokens->is(TokenType::Colon)) {
                return $lower;
            }
        }

        $this->tokens->expect(TokenType::Colon);
        $upper = $this->sliceBound();
        $step = $this->tokens->accept(TokenType::Colon) ? $this->sliceBound() : null;

        return new Slice($lower, $upper, $step, ...$this->tokens->span($start));
    }

    private function sliceBound(): ?Expr
    {
        return match ($this->tokens->current->type) {
            TokenType::Colon, TokenType::Comma, TokenType::Rsqb => null,
            default => $this->expression(),
        };
    }

    private function atom(): Expr
    {
        $token = $this->tokens->current;
        switch ($token->type) {
            case TokenType::Name:
                if ($this->tokens->isIdentifier()) {
                    $this->tokens->advance();

                    return new Name($token->text, ExprContext::Load, $token->line, $token->column, $token->endLine, $token->endColumn);
                }
                $constant = match ($token->text) {
                    'None' => Literal::constant(ConstantType::None, null, $token, $token),
                    'True' => Literal::constant(ConstantType::Bool, true, $token, $token),
                    'False' => Literal::constant(ConstantType::Bool, false, $token, $token),
                    default => $this->tokens->fail(),
                };
                $this->tokens->advance();

                return $constant;
            case TokenType::Number:
                return Literal::number($this->tokens->advance());
            case TokenType::String:
            case TokenType::FStringStart:
            case TokenType::TStringStart:
                return $this->strings();
            case TokenType::Ellipsis:
                $this->tokens->advance();

                return Literal::constant(ConstantType::Ellipsis, null, $token, $token);
            case TokenType::Lpar:
                return $this->parentheses();
            case TokenType::Lsqb:
                return $this->list();
            case TokenType::LBrace:
                return $this->braces();
            default:
                $this->tokens->fail();
        }
    }

    public function strings(): Expr
    {
        // Kept in a property, it would form a cycle that holds the tokens in memory after the parsing.
        return (new StringParser($this->tokens, $this))->strings();
    }

    /** A tuple, a generator or an expression in parentheses. */
    private function parentheses(): Expr
    {
        $start = $this->tokens->expect(TokenType::Lpar);
        if ($this->tokens->isKeyword('yield')) {
            $yield = $this->yieldExpression();
            $this->tokens->expect(TokenType::Rpar);

            return $yield;
        }
        if ($this->tokens->accept(TokenType::Rpar)) {
            return new Tuple([], ExprContext::Load, ...$this->tokens->span($start));
        }

        $operand = $this->tokens->next();
        $first = $this->tokens->is(TokenType::Star) ? $this->starred($this->expression(...)) : $this->namedExpression();
        if ($this->startsComprehension()) {
            $generators = $this->generators();
            $this->tokens->expect(TokenType::Rpar);

            return new GeneratorExp($first, $generators, ...$this->tokens->span($start));
        }
        if ($first instanceof Starred) {
            $this->requireBitwiseOr($first->value, $operand);
            if (!$this->tokens->is(TokenType::Comma)) {
                $this->tokens->fail('cannot use starred expression here');
            }
        }
        if (!$this->tokens->is(TokenType::Comma)) {
            $this->tokens->expect(TokenType::Rpar);

            return $first;
        }
        $items = $this->remainingItems($first, TokenType::Rpar);

        return new Tuple($items, ExprContext::Load, ...$this->tokens->span($start));
    }

    /** After `*` or `**`, a comprehension takes any expression, while a tuple or a dict takes only a `bitwise_or`. */
    private function requireBitwiseOr(Expr $expression, Token $start): void
    {
        $isLooser = $expression instanceof BoolOp
            || $expression instanceof Compare
            || $expression instanceof IfExp
            || $expression instanceof Lambda
            || ($expression instanceof UnaryOp && $expression->op === UnaryOperator::Not);

        // In parentheses any expression will do, and then it starts after the first token.
        if ($isLooser && $expression->lineno === $start->line && $expression->col_offset === $start->column) {
            $this->tokens->fail('invalid syntax', $start);
        }
    }

    private function list(): Expr
    {
        $start = $this->tokens->expect(TokenType::Lsqb);
        if ($this->tokens->accept(TokenType::Rsqb)) {
            return new List_([], ExprContext::Load, ...$this->tokens->span($start));
        }

        $first = $this->starNamedExpression();
        if ($this->startsComprehension()) {
            $generators = $this->generators();
            $this->tokens->expect(TokenType::Rsqb);

            return new ListComp($first, $generators, ...$this->tokens->span($start));
        }
        $items = $this->remainingItems($first, TokenType::Rsqb);

        return new List_($items, ExprContext::Load, ...$this->tokens->span($start));
    }

    /** A dict, a set or a comprehension of either. */
    private function braces(): Expr
    {
        $start = $this->tokens->expect(TokenType::LBrace);
        if ($this->tokens->accept(TokenType::RBrace)) {
            return new Dict([], [], ...$this->tokens->span($start));
        }
        if ($this->tokens->is(TokenType::DoubleStar)) {
            return $this->dictFromUnpacking($start);
        }

        $isPlainExpression = !$this->tokens->is(TokenType::Star) && !$this->startsAssignmentExpression();
        $first = $this->starNamedExpression();
        if ($isPlainExpression && $this->tokens->accept(TokenType::Colon)) {
            $value = $this->expression();
            if ($this->startsComprehension()) {
                $generators = $this->generators();
                $this->tokens->expect(TokenType::RBrace);

                return new DictComp($first, $value, $generators, ...$this->tokens->span($start));
            }

            return $this->dict($start, [$first], [$value]);
        }

        if ($this->startsComprehension()) {
            $generators = $this->generators();
            $this->tokens->expect(TokenType::RBrace);

            return new SetComp($first, $generators, ...$this->tokens->span($start));
        }
        $items = $this->remainingItems($first, TokenType::RBrace);

        return new Set($items, ...$this->tokens->span($start));
    }

    private function dictFromUnpacking(Token $start): Expr
    {
        $this->tokens->advance();
        $operand = $this->tokens->current;
        $mapping = $this->expression();
        if (!$this->startsComprehension()) {
            $this->requireBitwiseOr($mapping, $operand);

            return $this->dict($start, [null], [$mapping]);
        }
        $generators = $this->generators();
        $this->tokens->expect(TokenType::RBrace);

        return new DictComp($mapping, null, $generators, ...$this->tokens->span($start));
    }

    /**
     * @param list<?Expr> $keys
     * @param list<Expr> $values
     */
    private function dict(Token $start, array $keys, array $values): Dict
    {
        while ($this->tokens->accept(TokenType::Comma) && !$this->tokens->is(TokenType::RBrace)) {
            if ($this->tokens->accept(TokenType::DoubleStar)) {
                $keys[] = null;
                $values[] = $this->bitwiseOr();
                continue;
            }
            $keys[] = $this->expression();
            $this->tokens->expect(TokenType::Colon);
            $values[] = $this->expression();
        }
        $this->tokens->expect(TokenType::RBrace);

        return new Dict($keys, $values, ...$this->tokens->span($start));
    }

    /** @return non-empty-list<Expr> */
    private function remainingItems(Expr $first, TokenType $close): array
    {
        $items = [$first];
        while ($this->tokens->accept(TokenType::Comma) && !$this->tokens->is($close)) {
            $items[] = $this->starNamedExpression();
        }
        $this->tokens->expect($close);

        return $items;
    }

    private function startsComprehension(): bool
    {
        return $this->tokens->isKeyword('for')
            || ($this->tokens->isKeyword('async') && $this->tokens->next()->text === 'for');
    }

    /** @return non-empty-list<Comprehension> */
    private function generators(): array
    {
        $generators = [];
        do {
            $isAsync = $this->tokens->acceptKeyword('async');
            $this->tokens->expectKeyword('for');
            $target = $this->starTargets();
            $this->tokens->expectKeyword('in');
            $iterable = $this->disjunction();
            $conditions = [];
            while ($this->tokens->acceptKeyword('if')) {
                $conditions[] = $this->disjunction();
            }
            $generators[] = new Comprehension($target, $iterable, $conditions, (int) $isAsync);
        } while ($this->startsComprehension());

        return $generators;
    }

    /** `star_targets`: what a `for` assigns to. */
    public function starTargets(): Expr
    {
        $start = $this->tokens->current;
        $first = $this->starTarget();
        if (!$this->tokens->is(TokenType::Comma)) {
            return $first;
        }

        $targets = [$first];
        while ($this->tokens->accept(TokenType::Comma) && $this->startsExpression()) {
            $targets[] = $this->starTarget();
        }

        return new Tuple($targets, ExprContext::Store, ...$this->tokens->span($start));
    }

    public function starTarget(): Expr
    {
        $start = $this->tokens->current;
        $target = $start->type === TokenType::Star ? $this->starred($this->primary(...)) : $this->primary();

        return $this->asTarget($target, ExprContext::Store, $start);
    }

    /** The same expression as the target of an assignment or of a `del`. */
    public function asTarget(Expr $expression, ExprContext $context, Token $start): Expr
    {
        $span = [$expression->lineno, $expression->col_offset, $expression->end_lineno, $expression->end_col_offset];
        $convert = fn (Expr $item): Expr => $this->asTarget($item, $context, $start);

        return match (true) {
            $expression instanceof Name => new Name($expression->id, $context, ...$span),
            $expression instanceof Attribute => new Attribute($expression->value, $expression->attr, $context, ...$span),
            $expression instanceof Subscript => new Subscript($expression->value, $expression->slice, $context, ...$span),
            $expression instanceof Starred && $context === ExprContext::Store => new Starred($convert($expression->value), $context, ...$span),
            $expression instanceof Tuple => new Tuple(array_map($convert, $expression->elts), $context, ...$span),
            $expression instanceof List_ => new List_(array_map($convert, $expression->elts), $context, ...$span),
            default => $this->tokens->fail('cannot assign to this expression', $start),
        };
    }

    private function lambda(): Expr
    {
        $start = $this->tokens->advance();
        $parameters = $this->parameters(TokenType::Colon, false);
        $this->tokens->expect(TokenType::Colon);

        return new Lambda($parameters, $this->expression(), ...$this->tokens->span($start));
    }

    /** Parameters up to the closing token, which is not consumed. */
    public function parameters(TokenType $close, bool $withAnnotations): Arguments
    {
        $positionalOnly = $positional = $keywordOnly = $defaults = $keywordDefaults = [];
        $variadic = $keywords = null;
        $afterSlash = $afterStar = false;

        while (!$this->tokens->is($close)) {
            $token = $this->tokens->current;
            if ($this->tokens->accept(TokenType::Slash)) {
                if ($afterSlash || $afterStar || $positional === []) {
                    $this->tokens->fail('invalid position of / in parameters', $token);
                }
                $afterSlash = true;
                [$positionalOnly, $positional] = [$positional, []];
            } elseif ($this->tokens->accept(TokenType::Star)) {
                if ($afterStar) {
                    $this->tokens->fail('* argument may appear only once', $token);
                }
                $afterStar = true;
                if (!$this->tokens->is(TokenType::Comma)) {
                    $variadic = $this->parameter($withAnnotations, true);
                } elseif ($this->tokens->next()->type !== TokenType::Name) {
                    $this->tokens->fail('named parameters must follow bare *', $token);
                }
            } elseif ($this->tokens->accept(TokenType::DoubleStar)) {
                $keywords = $this->parameter($withAnnotations);
                $this->tokens->accept(TokenType::Comma);
                break;
            } else {
                $parameter = $this->parameter($withAnnotations);
                $default = $this->tokens->accept(TokenType::Equal) ? $this->expression() : null;
                if ($afterStar) {
                    $keywordOnly[] = $parameter;
                    $keywordDefaults[] = $default;
                } else {
                    $positional[] = $parameter;
                    if ($default !== null) {
                        $defaults[] = $default;
                    } elseif ($defaults !== []) {
                        $this->tokens->fail('parameter without a default follows parameter with a default', $token);
                    }
                }
            }
            if (!$this->tokens->accept(TokenType::Comma)) {
                break;
            }
        }

        return new Arguments($positionalOnly, $positional, $variadic, $keywordOnly, $keywordDefaults, $keywords, $defaults);
    }

    private function parameter(bool $withAnnotation, bool $isVariadic = false): Arg
    {
        $name = $this->tokens->expectIdentifier();
        $annotation = null;
        if ($withAnnotation && $this->tokens->accept(TokenType::Colon)) {
            $annotation = $isVariadic ? $this->starExpression() : $this->expression();
        }

        return new Arg($name->text, $annotation, null, ...$this->tokens->span($name));
    }

    /** False at a token that can only close or continue what came before, such as `)`, `=` or a line break. */
    public function startsExpression(): bool
    {
        return match ($this->tokens->current->type) {
            TokenType::Number, TokenType::String, TokenType::Ellipsis, TokenType::FStringStart, TokenType::TStringStart,
            TokenType::Lpar, TokenType::Lsqb, TokenType::LBrace,
            TokenType::Minus, TokenType::Plus, TokenType::Tilde, TokenType::Star => true,
            TokenType::Name => $this->tokens->isIdentifier()
                || in_array($this->tokens->current->text, ['None', 'True', 'False', 'not', 'lambda', 'await'], true),
            default => false,
        };
    }

    /** Forgets the nesting of an expression that was abandoned halfway. */
    public function reset(): void
    {
        $this->depth = 0;
    }

    private function enter(): void
    {
        if (++$this->depth > self::MAX_DEPTH) {
            $this->tokens->fail('too many nested expressions');
        }
    }
}
