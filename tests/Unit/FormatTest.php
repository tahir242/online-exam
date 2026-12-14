<?php

namespace Tests\Unit;

use App\Support\Format;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FormatTest extends TestCase
{
    public static function marksProvider(): array
    {
        return [
            'null' => [null, '—'],
            'integer' => [5, '5'],
            'trailing zeros' => ['2.50', '2.5'],
            'two decimals' => [1.25, '1.25'],
            'rounded' => [1.005, '1.01'],
            'zero' => [0, '0'],
        ];
    }

    #[DataProvider('marksProvider')]
    public function test_marks_are_shown_without_needless_decimals(mixed $value, string $expected): void
    {
        $this->assertSame($expected, Format::marks($value));
    }

    public static function durationProvider(): array
    {
        return [
            [0, ''],
            [45, '45 min'],
            [60, '1 h'],
            [90, '1 h 30 min'],
            [185, '3 h 5 min'],
        ];
    }

    #[DataProvider('durationProvider')]
    public function test_duration_is_written_in_hours_and_minutes(int $minutes, string $expected): void
    {
        $this->assertSame($expected, Format::duration($minutes));
    }
}
