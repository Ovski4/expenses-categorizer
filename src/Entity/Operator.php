<?php

namespace App\Entity;

abstract class Operator
{
    public const EQUALS = 'equals';
    public const GREATER_THAN_OR_EQUAL = 'greater than or equal';
    public const LOWER_THAN_OR_EQUAL = 'lower than or equal';

    public const SYMBOLS = [
        self::EQUALS => '=',
        self::GREATER_THAN_OR_EQUAL => '≥',
        self::LOWER_THAN_OR_EQUAL => '≤',
    ];

    /**
     * @return array<int, string>
     */
    public static function getAll(): array
    {
        return array_keys(self::SYMBOLS);
    }
}
