<?php

/**
 * Copyright 2017, 2018 Alexey Kopytko <alexey@kopytko.com>
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * http://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 */

declare(strict_types=1);

namespace Tests\Pipeline;

use function abs;
use function array_fill;

use ArrayIterator;
use IteratorIterator;

use function mt_rand;
use function mt_srand;
use function ord;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function Pipeline\map;

use Pipeline\Standard;

use function Pipeline\take;
use function range;
use function sin;

/**
 * @internal
 */
#[CoversClass(Standard::class)]
final class ReservoirTest extends TestCase
{
    protected function setUp(): void
    {
        mt_srand(0);
    }

    public function testRandomSeed(): void
    {
        $this->assertSame(
            [20, 17, 11, 13, 18, 13],
            take(range(0, 5))->map(function () {
                return mt_rand(10, 20);
            })->toList()
        );
    }

    public function testNoop(): void
    {
        $pipeline = new Standard();
        $this->assertSame([], $pipeline->reservoir(1000));
    }

    public static function provideInputs(): iterable
    {
        yield 'no change expected' => [['a', 'b', 'c'], 3, ['a', 'b', 'c']];

        yield [['a', 'b', 'c'], -1, []];

        yield [['a', 'b', 'c'], 0, []];

        yield [['a', 'b', 'c'], 1, ['c']];

        yield [['a', 'b', 'c'], 2, ['a', 'b']];

        yield [['a', 'b', 'c'], 4, ['a', 'b', 'c']];

        yield [['a', 'b', 'c', 'd', 'e', 'f'], 2, ['f', 'b']];

        yield [['a', 'b', 'c', 'd', 'e', 'f'], 3, ['d', 'b', 'c']];

        yield [['a', 'b', 'c', 'd', 'e', 'f'], 4, ['a', 'b', 'c', 'f']];

        yield 'a thousand of numbers' => [range(0, 1000), 10, [
            838,
            96,
            381,
            971,
            87,
            715,
            589,
            168,
            693,
            366,
        ]];
    }

    #[DataProvider('provideInputs')]
    public function testSampleFromGenerator(array $input, int $size, array $expected): void
    {
        $this->assertSame($expected, map(static function () use ($input) {
            yield from $input;
        })->reservoir($size));
    }

    #[DataProvider('provideInputs')]
    public function testSampleFromArray(array $input, int $size, array $expected): void
    {
        $this->assertSame($expected, take($input)->reservoir($size));
    }

    #[DataProvider('provideInputs')]
    public function testSampleFromIterator(array $input, int $size, array $expected): void
    {
        $input = new IteratorIterator(new ArrayIterator($input));

        $this->assertSame($expected, take($input)->reservoir($size));
    }

    public static function provideWeightedInputs(): iterable
    {
        $weightFn = static function (string $input): float {
            return abs(sin(ord($input[0])));
        };

        yield 'no change expected' => [['a', 'b', 'c'], 3, $weightFn, ['a', 'b', 'c']];

        yield [['a', 'b', 'c'], -1, $weightFn, []];

        yield [['a', 'b', 'c'], 0, $weightFn, []];

        yield [['a', 'b', 'c'], 1, $weightFn, ['c']];

        yield [['a', 'b', 'c'], 2, $weightFn, ['a', 'c']];

        yield [['a', 'b', 'c'], 4, $weightFn, ['a', 'b', 'c']];

        $weightFnInt = static function (int $input): float {
            return abs(sin($input / 1000));
        };

        yield 'a thousand of numbers' => [range(0, 1000), 5, $weightFnInt, [
            903,
            276,
            330,
            722,
            224,
        ]];

        yield 'zero weights' => [['a', 'b', 'c', 'd'], 2, static fn(): float => 0.0, ['a', 'b']];
    }

    #[DataProvider('provideWeightedInputs')]
    public function testWeightedSampleFromGenerator(array $input, int $size, callable $weightFn, array $expected): void
    {
        $pipeline = map(static function () use ($input) {
            yield from $input;
        });

        $this->assertSame($expected, $pipeline->reservoir($size, $weightFn));

        if ($size > 0) {
            return;
        }

        $this->assertSame([], $pipeline->toList());
    }

    #[DataProvider('provideWeightedInputs')]
    public function testWeightedSampleFromArray(array $input, int $size, callable $weightFn, array $expected): void
    {
        $this->assertSame($expected, take($input)->reservoir($size, $weightFn));
    }

    #[DataProvider('provideWeightedInputs')]
    public function testWeightedSampleFromIterator(array $input, int $size, callable $weightFn, array $expected): void
    {
        $input = new IteratorIterator(new ArrayIterator($input));

        $this->assertSame($expected, take($input)->reservoir($size, $weightFn));
    }

    public function testWeightedSampleUniformDistribution(): void
    {
        $items = range(0, 9);
        $weightFn = static fn(): float => 1.0;

        $counts = take(range(1, 2000))
            ->map(static fn() => yield from take($items)->reservoir(5, $weightFn))
            ->fold(
                array_fill(0, 10, 0),
                static function (array $counts, int $value): array {
                    ++$counts[$value];

                    return $counts;
                }
            );

        foreach ($counts as $index => $count) {
            $this->assertGreaterThan(800, $count, "Uniform weighted sampling under-sampled item {$index}");
            $this->assertLessThan(1200, $count, "Uniform weighted sampling over-sampled item {$index}");
        }
    }
}
