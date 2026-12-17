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
use Pipeline\Standard;

use function Pipeline\take;

/**
 * @internal
 */
#[CoversClass(Standard::class)]
final class ChunkTest extends TestCase
{
    public static function provideArrays(): iterable
    {
        yield [false, 3, [], []];

        yield [false, 3, [1, 2, 3, 4, 5], [[1, 2, 3], [4, 5]]];

        yield [null, 1, [1, 2, 3, 4, 5], [[1], [2], [3], [4], [5]]];

        yield [true, 3, [1, 2, 3, 4, 5], [[1, 2, 3], [3 => 4, 4 => 5]]];

        yield [true, 2, ['a' => 1, 'b' => 2, 'c' => 3], [['a' => 1, 'b' => 2], ['c' => 3]]];

        yield [false, 2, ['a' => 1, 'b' => 2, 'c' => 3], [[1, 2], [3]]];
    }

    public static function provideIterables(): iterable
    {
        foreach (self::provideArrays() as [$preserve_keys, $length, $input, $expected]) {
            foreach (self::wrapArray($input) as $label => $iterator) {
                yield [$preserve_keys, $length, $iterator, $expected];
            }
        }
    }

    #[DataProvider('provideIterables')]
    public function testChunk(?bool $preserve_keys, int $length, iterable $input, array $expected): void
    {
        $pipeline = take($input);

        if (null === $preserve_keys) {
            $pipeline->chunk($length);
        } else { // @phpstan-ignore-line
            $pipeline->chunk($length, $preserve_keys);
        }

        $this->assertSame($expected, $pipeline->toArray($preserve_keys ?? false));
    }

    #[DataProvider('provideIterables')]
    public function testChunkBy(?bool $preserve_keys, int $length, iterable $input, array $expected): void
    {
        $pipeline = take($input);

        if (null === $preserve_keys) {
            $pipeline->chunkBy(self::infiniteGenerator($length));
        } else { // @phpstan-ignore-line
            $pipeline->chunkBy(self::infiniteGenerator($length), $preserve_keys);
        }

        $this->assertSame($expected, $pipeline->toArray($preserve_keys ?? false));
    }

    private static function infiniteGenerator(int $number): iterable
    {
        do {
            yield $number;
        } while (true);
    }

    public function testChunkNoop(): void
    {
        $pipeline = new Standard();

        $pipeline->chunk(100);

        $this->assertSame([], $pipeline->toList());
    }

    public static function provideNonPositiveLengths(): iterable
    {
        return take([0, -1, -5])->map(static function (int $length) {
            foreach (self::wrapArray([1, 2, 3]) as $label => $input) {
                yield "{$label} length {$length}" => [$length, $input];
            }
        });
    }

    #[DataProvider('provideNonPositiveLengths')]
    public function testChunkNonPositiveLength(int $length, iterable $input): void
    {
        $pipeline = take($input)->chunk($length);

        $this->assertSame([], $pipeline->toList(), 'Non-positive chunk length must yield an empty pipeline');
        $this->assertSame([], $pipeline->cast(fn($x) => $x)->toList(), 'Pipeline must stay primed after non-positive chunk length');
    }
}
