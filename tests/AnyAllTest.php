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

use function is_null;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

use function Pipeline\map;

use Pipeline\Standard;

use function Pipeline\take;
use function strpos;

/**
 * @internal
 */
#[CoversClass(Standard::class)]
final class AnyAllTest extends TestCase
{
    public static function provideEmptyPipelines(): iterable
    {
        yield 'unprimed' => [new Standard()];
        yield from self::pipelinesForInput([]);
    }

    #[DataProvider('provideEmptyPipelines')]
    public function testAnyEmpty(Standard $pipeline): void
    {
        $this->assertFalse($pipeline->any(), 'any() on an empty pipeline must return false');
    }

    #[DataProvider('provideEmptyPipelines')]
    public function testAllEmpty(Standard $pipeline): void
    {
        $this->assertTrue($pipeline->all(), 'all() on an empty pipeline must return true');
    }

    public static function provideMixedPipelines(): iterable
    {
        yield from self::pipelinesForInput([1, 2, 3, 4]);
    }

    #[DataProvider('provideMixedPipelines')]
    public function testAnyWithPredicate(Standard $pipeline): void
    {
        $this->assertTrue($pipeline->any(fn(int $n) => $n > 3), 'any() must return true when an element matches');
    }

    #[DataProvider('provideMixedPipelines')]
    public function testAnyWithoutMatch(Standard $pipeline): void
    {
        $this->assertFalse($pipeline->any(fn(int $n) => $n > 10), 'any() must return false when no element matches');
    }

    #[DataProvider('provideMixedPipelines')]
    public function testAllMatching(Standard $pipeline): void
    {
        $this->assertTrue($pipeline->all(fn(int $n) => $n > 0), 'all() must return true when all elements match');
    }

    #[DataProvider('provideMixedPipelines')]
    public function testAllWithNonMatch(Standard $pipeline): void
    {
        $this->assertFalse($pipeline->all(fn(int $n) => $n < 4), 'all() must return false when an element fails');
    }

    public function testAnyMatchesNullValue(): void
    {
        $this->assertTrue(take([1, null, 2])->any(is_null(...)), 'any() must return true even when the matching element is null');
    }

    public function testAnyDefaultAndStrictMode(): void
    {
        $this->assertFalse(take([0, '', false, null, []])->any(), 'any() without predicate must treat falsy values as non-matching');
        $this->assertTrue(take([0, '', 1])->any(), 'any() without predicate must return true for truthy value');
        $this->assertTrue(take([null, false, 0])->any(strict: true), 'any(strict: true) must treat 0 as matching');
        $this->assertFalse(take([null, false])->any(strict: true), 'any(strict: true) must treat null and false as non-matching');
        $this->assertTrue(
            take(['abc', 'def'])->any(static fn(string $s) => strpos($s, 'a'), strict: true),
            'any(strict: true) must treat callback result 0 as matching'
        );
    }

    public function testAllDefaultAndStrictMode(): void
    {
        $this->assertFalse(take([1, 0, 2])->all(), 'all() without predicate must return false on falsy values');
        $this->assertTrue(take([1, 'a', true])->all(), 'all() without predicate must return true when all values are truthy');
        $this->assertTrue(take([0, '', []])->all(strict: true), 'all(strict: true) must allow falsy values other than null and false');
        $this->assertFalse(take([0, null])->all(strict: true), 'all(strict: true) must reject null');
        $this->assertFalse(take([0, false])->all(strict: true), 'all(strict: true) must reject false');
    }

    public function testAnyShortCircuitsOnInfiniteGenerator(): void
    {
        $pulled = 0;

        $naturals = map(static function () use (&$pulled) {
            $n = 1;
            while (true) {
                ++$pulled;
                yield $n++;
            }
        });

        $this->assertTrue($naturals->any(fn(int $n) => 3 === $n));
        $this->assertSame(3, $pulled, 'any() must stop pulling once a match is found');
    }

    public function testAllShortCircuitsOnInfiniteGenerator(): void
    {
        $pulled = 0;

        $naturals = map(static function () use (&$pulled) {
            $n = 1;
            while (true) {
                ++$pulled;
                yield $n++;
            }
        });

        $this->assertFalse($naturals->all(fn(int $n) => $n < 3));
        $this->assertSame(3, $pulled, 'all() must stop pulling once a non-match is found');
    }
}
