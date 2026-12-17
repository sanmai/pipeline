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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

use function Pipeline\map;

use Pipeline\Standard;

use function Pipeline\take;

use RuntimeException;

/**
 * @internal
 */
#[CoversClass(Standard::class)]
final class WindowTest extends TestCase
{
    public function testWindowUnprimed(): void
    {
        $pipeline = new Standard();

        $this->assertSame([], $pipeline->window(2)->toList(), 'Unprimed pipeline must remain empty');
    }

    public static function provideWindowCases(): iterable
    {
        yield 'empty' => [[], 2, []];
        yield 'shorter than window' => [[1, 2], 3, []];
        yield 'exact window size' => [[1, 2, 3], 3, [[1, 2, 3]]];
        yield 'size 1' => [[1, 2, 3], 1, [[1], [2], [3]]];
        yield 'size 2' => [[1, 2, 3, 4], 2, [[1, 2], [2, 3], [3, 4]]];
        yield 'size 3' => [[1, 2, 3, 4, 5], 3, [[1, 2, 3], [2, 3, 4], [3, 4, 5]]];
        yield 'associative input reindexes each window' => [['a' => 10, 'b' => 20, 'c' => 30], 2, [[10, 20], [20, 30]]];
    }

    public static function provideWindowIterables(): iterable
    {
        return take(self::provideWindowCases())
            ->tuples()
            ->map(static function (array $tuple) {
                [$caseName, [$input, $size, $expected]] = $tuple;

                foreach (self::wrapArray($input) as $label => $iterable) {
                    yield "{$caseName} ({$label})" => [$iterable, $size, $expected];
                }
            });
    }

    #[DataProvider('provideWindowIterables')]
    public function testWindow(iterable $input, int $size, array $expected): void
    {
        $this->assertSame($expected, take($input)->window($size)->toAssoc());
    }

    public static function provideNonPositiveSizes(): iterable
    {
        return take([0, -1, -3])->map(static function (int $size) {
            foreach (self::wrapArray([1, 2, 3]) as $label => $input) {
                yield "{$label} size={$size}" => [$size, $input];
            }
        });
    }

    #[DataProvider('provideNonPositiveSizes')]
    public function testWindowNonPositiveSize(int $size, iterable $input): void
    {
        $pipeline = take($input)->window($size);

        $this->assertSame([], $pipeline->toList(), 'Non-positive window size must produce an empty pipeline');
        $this->assertSame([], $pipeline->toList(), 'Non-positive window size must leave an empty reusable array');
    }

    public function testWindowNonPositiveSizeIsLazy(): void
    {
        $pipeline = map(static function () {
            throw new RuntimeException('Generator must not be consumed for non-positive window size');
            yield 1;
        });

        $this->assertSame([], $pipeline->window(0)->toList());
    }

    public function testWindowWithUnpackAndInfiniteGenerator(): void
    {
        $deltas = take([10, 13, 19, 20])
            ->window(2)
            ->unpack(fn(int $prev, int $curr) => $curr - $prev)
            ->toList();

        $this->assertSame([3, 6, 1], $deltas, 'window(2) must compose with unpack()');

        $pulled = 0;
        $naturals = map(static function () use (&$pulled) {
            $n = 1;
            while (true) {
                ++$pulled;
                yield $n++;
            }
        });

        $windows = $naturals->window(2)->slice(0, 3)->toList();

        $this->assertSame([[1, 2], [2, 3], [3, 4]], $windows, 'window() must operate lazily on infinite generators');
        $this->assertSame(4, $pulled, 'window(2)->slice(0, 3) must pull only 4 elements from upstream');
    }
}
