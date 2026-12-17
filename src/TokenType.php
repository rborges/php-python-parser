<?php

declare(strict_types=1);

namespace RBorges\PythonParser;

/** The values are the names in CPython's Grammar/Tokens, plus NL and COMMENT. */
enum TokenType: string
{
    case EndMarker = 'ENDMARKER';
    case Name = 'NAME';
    case Number = 'NUMBER';
    case String = 'STRING';
    case Newline = 'NEWLINE';
    case Nl = 'NL';
    case Comment = 'COMMENT';
    case Indent = 'INDENT';
    case Dedent = 'DEDENT';
    case FStringStart = 'FSTRING_START';
    case FStringMiddle = 'FSTRING_MIDDLE';
    case FStringEnd = 'FSTRING_END';
    case TStringStart = 'TSTRING_START';
    case TStringMiddle = 'TSTRING_MIDDLE';
    case TStringEnd = 'TSTRING_END';

    case Lpar = 'LPAR';
    case Rpar = 'RPAR';
    case Lsqb = 'LSQB';
    case Rsqb = 'RSQB';
    case Colon = 'COLON';
    case Comma = 'COMMA';
    case Semi = 'SEMI';
    case Plus = 'PLUS';
    case Minus = 'MINUS';
    case Star = 'STAR';
    case Slash = 'SLASH';
    case VBar = 'VBAR';
    case Amper = 'AMPER';
    case Less = 'LESS';
    case Greater = 'GREATER';
    case Equal = 'EQUAL';
    case Dot = 'DOT';
    case Percent = 'PERCENT';
    case LBrace = 'LBRACE';
    case RBrace = 'RBRACE';
    case EqEqual = 'EQEQUAL';
    case NotEqual = 'NOTEQUAL';
    case LessEqual = 'LESSEQUAL';
    case GreaterEqual = 'GREATEREQUAL';
    case Tilde = 'TILDE';
    case Circumflex = 'CIRCUMFLEX';
    case LeftShift = 'LEFTSHIFT';
    case RightShift = 'RIGHTSHIFT';
    case DoubleStar = 'DOUBLESTAR';
    case PlusEqual = 'PLUSEQUAL';
    case MinEqual = 'MINEQUAL';
    case StarEqual = 'STAREQUAL';
    case SlashEqual = 'SLASHEQUAL';
    case PercentEqual = 'PERCENTEQUAL';
    case AmperEqual = 'AMPEREQUAL';
    case VBarEqual = 'VBAREQUAL';
    case CircumflexEqual = 'CIRCUMFLEXEQUAL';
    case LeftShiftEqual = 'LEFTSHIFTEQUAL';
    case RightShiftEqual = 'RIGHTSHIFTEQUAL';
    case DoubleStarEqual = 'DOUBLESTAREQUAL';
    case DoubleSlash = 'DOUBLESLASH';
    case DoubleSlashEqual = 'DOUBLESLASHEQUAL';
    case At = 'AT';
    case AtEqual = 'ATEQUAL';
    case RArrow = 'RARROW';
    case Ellipsis = 'ELLIPSIS';
    case ColonEqual = 'COLONEQUAL';
    case Exclamation = 'EXCLAMATION';

    /** Operators and delimiters by their text. */
    public const array OPERATORS = [
        '(' => self::Lpar,
        ')' => self::Rpar,
        '[' => self::Lsqb,
        ']' => self::Rsqb,
        ':' => self::Colon,
        ',' => self::Comma,
        ';' => self::Semi,
        '+' => self::Plus,
        '-' => self::Minus,
        '*' => self::Star,
        '/' => self::Slash,
        '|' => self::VBar,
        '&' => self::Amper,
        '<' => self::Less,
        '>' => self::Greater,
        '=' => self::Equal,
        '.' => self::Dot,
        '%' => self::Percent,
        '{' => self::LBrace,
        '}' => self::RBrace,
        '==' => self::EqEqual,
        '!=' => self::NotEqual,
        '<=' => self::LessEqual,
        '>=' => self::GreaterEqual,
        '~' => self::Tilde,
        '^' => self::Circumflex,
        '<<' => self::LeftShift,
        '>>' => self::RightShift,
        '**' => self::DoubleStar,
        '+=' => self::PlusEqual,
        '-=' => self::MinEqual,
        '*=' => self::StarEqual,
        '/=' => self::SlashEqual,
        '%=' => self::PercentEqual,
        '&=' => self::AmperEqual,
        '|=' => self::VBarEqual,
        '^=' => self::CircumflexEqual,
        '<<=' => self::LeftShiftEqual,
        '>>=' => self::RightShiftEqual,
        '**=' => self::DoubleStarEqual,
        '//' => self::DoubleSlash,
        '//=' => self::DoubleSlashEqual,
        '@' => self::At,
        '@=' => self::AtEqual,
        '->' => self::RArrow,
        '...' => self::Ellipsis,
        ':=' => self::ColonEqual,
        '!' => self::Exclamation,
    ];
}
