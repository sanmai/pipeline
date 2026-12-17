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

use function Pipeline\fromValues;
use function Pipeline\map;

use Pipeline\Standard;

use function Pipeline\take;

/**
 * @internal
 */
#[CoversClass(Standard::class)]
final class TakeWhileTest extends TestCase
{
    public function testTakeWhileEmpty(): void
    {
        $pipeline = new Standard();

        $result = $pipeline
            ->takeWhile(fn($number) => true)
            ->toList();

        $this->assertSame([], $result, 'Unprimed pipeline must remain empty');
    }

    public static function providePrefixInputs(): iterable
    {
        yield from self::pipelinesForInput([1, 2, 3, 4, 1, 2]);
    }

    #[DataProvider('providePrefixInputs')]
    public function testTakeWhilePrefix(Standard $pipeline): void
    {
        $result = $pipeline
            ->takeWhile(fn(int $number) => $number < 4)
            ->toList();

        $this->assertSame([1, 2, 3], $result, 'takeWhile() must stop at the first non-matching element');
    }

    public function testTakeWhilePreservesKeys(): void
    {
        $result = take(['a' => 1, 'b' => 2, 'c' => 5, 'd' => 1])
            ->takeWhile(fn(int $number) => $number < 5)
            ->toAssoc();

        $this->assertSame(['a' => 1, 'b' => 2], $result, 'takeWhile() must preserve original keys');
    }

    public function testTakeWhileNoneMatch(): void
    {
        $result = take([5, 1, 2])
            ->takeWhile(fn(int $number) => $number < 5)
            ->toList();

        $this->assertSame([], $result, 'takeWhile() must yield empty when first element fails predicate');
    }

    public function testTakeWhileAllMatch(): void
    {
        $result = take([1, 2, 3])
            ->takeWhile(fn(int $number) => $number < 10)
            ->toList();

        $this->assertSame([1, 2, 3], $result, 'takeWhile() must yield all elements when every element matches');
    }

    public function testTakeWhileStopsPullingFromUpstream(): void
    {
        $pulled = 0;

        $pipeline = map(function () use (&$pulled) {
            foreach ([1, 2, 3, 4, 5] as $value) {
                ++$pulled;
                yield $value;
            }
        });

        $result = $pipeline
            ->takeWhile(function (int $number): bool {
                $this->assertLessThanOrEqual(3, $number, 'Predicate must not be called past first non-matching element');

                return $number < 3;
            })
            ->toList();

        $this->assertSame([1, 2], $result);
        $this->assertSame(3, $pulled, 'takeWhile() must stop pulling upstream values once predicate fails');
    }

    public function testTakeWhileOnInfiniteGenerator(): void
    {
        $naturals = map(static function () {
            $n = 1;
            while (true) {
                yield $n++;
            }
        });

        $result = $naturals
            ->takeWhile(fn(int $n) => $n <= 5)
            ->toList();

        $this->assertSame([1, 2, 3, 4, 5], $result, 'takeWhile() must terminate on infinite generators');
    }

    public function testTakeWhileTruthyCallback(): void
    {
        $result = fromValues(1, 'hello', '0', 2)
            ->takeWhile(fn($value) => (bool) $value)
            ->toList();

        $this->assertSame([1, 'hello'], $result);
    }

    public function testSkipWhileAndTakeWhileComposition(): void
    {
        $result = take([1, 2, 3, 4, 5, 6, 1, 2])
            ->skipWhile(fn(int $n) => $n < 3)
            ->takeWhile(fn(int $n) => $n <= 5)
            ->toList();

        $this->assertSame([3, 4, 5], $result, 'skipWhile() and takeWhile() must compose cleanly');
    }
}
