<?php
declare(strict_types=1);

namespace App\Service;

final class PriorityLevels
{
    public const LEVELS = [
        1 => ['label' => 'Faible', 'tone' => 'green'],
        2 => ['label' => 'Normale', 'tone' => 'blue'],
        3 => ['label' => 'Élevée', 'tone' => 'orange'],
        4 => ['label' => 'Urgente', 'tone' => 'red'],
    ];

    public static function label(int $value): string
    {
        return self::LEVELS[$value]['label'] ?? 'Non définie';
    }

    public static function tone(int $value): string
    {
        return self::LEVELS[$value]['tone'] ?? 'gray';
    }

    public static function isValid(int $value): bool
    {
        return isset(self::LEVELS[$value]);
    }
}
