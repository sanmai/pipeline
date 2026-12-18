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

use function array_map;

use ArrayIterator;
use LimitIterator;

use function max;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use function Pipeline\fromArray;
use function Pipeline\map;

use Pipeline\Standard;

use function Pipeline\take;
use function Pipeline\zip;
use function range;

/**
 * @internal
 */
#[CoversClass(Standard::class)]
final class ZipTest extends TestCase
{
    public function testZipArray(): void
    {
        $pipeline = new Standard();

        $pipeline->zip([1, 2], [3, 4]);
        $this->assertSame([[1, 3], [2, 4]], $pipeline->toList());

        $array = [[1, 2, 3], [4, 5, 6], [7, 8, 9]];

        $pipeline = new Standard();

        $pipeline->zip(...$array);

        $this->assertSame(array_map(null, ...$array), $pipeline->toList());
    }

    public function testZipSelf(): void
    {
        $pipeline = fromArray([1, 2]);

        $pipeline->zip(fromArray([3, 4]));

        $this->assertSame([[1, 3], [2, 4]], $pipeline->toList());
    }

    public function testZipGenerator(): void
    {
        $pipeline = map(function () {
            yield 1;
            yield 2;
        });

        $pipeline->zip(map(function () {
            yield 3;
            yield 4;
        }));

        $this->assertSame([[1, 3], [2, 4]], $pipeline->toList());
    }

    public function testNoop(): void
    {
        $pipeline = new Standard();
        $pipeline->zip([3, 4]);

        $this->assertSame([3, 4], $pipeline->toList());
    }

    public function testZipEmpty(): void
    {
        $this->assertSame([], take([])->zip([1, 2, 3])->toList());
    }

    public function testZipKeepsKeys(): void
    {
        $actual = take(['a' => 1, 'b' => 2])
            ->zip([3, 4])
            ->toAssoc();

        $this->assertSame(['a' => [1, 3], 'b' => [2, 4]], $actual, 'Zip must keep the keys of the base sequence');
    }

    public function testZipUnequalLengths(): void
    {
        $actual = take(['a', 'b', 'c'])
            ->zip([1, 2], [3])
            ->toList();

        $this->assertSame([
            ['a', 1, 3],
            ['b', 2, null],
            ['c', null, null],
        ], $actual);
    }

    public function testZipUnevenLengths(): void
    {
        $actual = take(['a', 'b', 'c'])
            ->zip([1], [2, 3])
            ->toList();

        $this->assertSame([
            ['a', 1, 2],
            ['b', null, 3],
            ['c', null, null],
        ], $actual);
    }

    public function testZipOverShortIndex(): void
    {
        $actual = take(['a', 'b', 'c'])
            ->zip(range(1, 10), range(10, 100, 10))
            ->toList();

        $this->assertSame([
            ['a', 1, 10],
            ['b', 2, 20],
            ['c', 3, 30],
        ], $actual);
    }

    public function testZipNothing(): void
    {
        $pipeline = new Standard();

        $this->assertSame([], $pipeline->zip([])->toList());
    }

    public function testZipNothingNothing(): void
    {
        $pipeline = new Standard();

        $this->assertSame([], $pipeline->zip()->toList());
    }

    public function testZipStringKeyedInputs(): void
    {
        $inputs = ['second' => [1, 2], 'third' => [3, 4]];

        $actual = take(['a', 'b'])
            ->zip(...$inputs)
            ->toList();

        $this->assertSame([
            ['a', 1, 3],
            ['b', 2, 4],
        ], $actual, 'Zip must produce lists no matter how the inputs were keyed');
    }

    public function testUnpackZipOfStringKeyedInputs(): void
    {
        $inputs = ['second' => [1, 2], 'third' => [3, 4]];

        $actual = take(['a', 'b'])
            ->zip(...$inputs)
            ->unpack(fn(string $a, int $b, int $c) => "{$a}{$b}{$c}")
            ->toList();

        $this->assertSame(['a13', 'b24'], $actual, 'Zipped tuples must unpack positionally, not as named arguments');
    }

    public function testExample(): void
    {
        $iterable = range(5, 7);
        $pipeline = take($iterable);
        $pipeline->zip(
            range(1, 3),
            map(function () {
                yield 1;
                yield 2;
                yield 3;
            })
        );

        $pipeline->unpack(function (int $a, int $b, int $c) {
            return $a - $b - $c;
        });

        $this->assertSame(6, $pipeline->reduce());
    }

    public function testExampleFromReadme(): void
    {
        $iterableA = new ArrayIterator([1, 2, 3]);
        $iterableB = new ArrayIterator([3, 2, 1]);
        $iterableC = new ArrayIterator([2, 3, 1]);

        $pipeline = take($iterableA);
        $pipeline->zip($iterableB, $iterableC);
        $pipeline->unpack(function ($elementOfA, $elementOfB, $elementOfC) {
            return max($elementOfA, $elementOfB, $elementOfC);
        });

        $this->assertSame(9, $pipeline->reduce());
    }

    public function testAnotherExampleForReadme(): void
    {
        $iterableA = new ArrayIterator([1, 2, 3]);
        $iterableB = new ArrayIterator([3, 2, 1]);
        $iterableC = new ArrayIterator([2, 3, 1]);

        $pipeline = zip($iterableA, $iterableB, $iterableC);
        $pipeline->unpack(function ($elementOfA, $elementOfB, $elementOfC) {
            return max($elementOfA, $elementOfB, $elementOfC);
        });

        $this->assertSame(9, $pipeline->reduce());
    }

    public function testZipWithFilteredPipeline(): void
    {
        $filtered = take(new ArrayIterator([0, 10, 0, 20, 30]))->filter();

        $actual = take([1, 2, 3])
            ->zip($filtered)
            ->toList();

        $this->assertSame(
            [[1, 10], [2, 20], [3, 30]],
            $actual,
            'Zip must rewind CallbackFilterIterator inputs before reading'
        );
    }

    public function testZipWithLimitIterator(): void
    {
        $limited = new LimitIterator(new ArrayIterator([10, 20, 30, 40]), 1, 2);

        $actual = take([1, 2, 3])
            ->zip($limited)
            ->toList();

        $this->assertSame(
            [[1, 20], [2, 30], [3, null]],
            $actual,
            'Zip must rewind LimitIterator inputs before reading'
        );
    }

    public function testZipWithAlreadyStartedGenerator(): void
    {
        $generator = (static function () {
            yield 10;
            yield 20;
            yield 30;
        })();

        $generator->rewind();
        $generator->next();

        $actual = take([1, 2])
            ->zip($generator)
            ->toList();

        $this->assertSame(
            [[1, 20], [2, 30]],
            $actual,
            'Zip must continue from current position of an already-started generator'
        );
    }
}
