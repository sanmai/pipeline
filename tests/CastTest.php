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

use ArgumentCountError;
use ArrayIterator;
use Generator;

use const M_PI;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function pi;
use function Pipeline\map;

use Pipeline\Standard;

use function Pipeline\take;

use Throwable;

/**
 * @internal
 */
#[CoversClass(Standard::class)]
final class CastTest extends TestCase
{
    public function testCastGenerator(): void
    {
        $result = [];

        // @phpstan-ignore-next-line
        foreach (take([1, 2, 3])->cast(function (int $i) {
            yield $i;
        }) as $generator) {
            $this->assertInstanceOf(Generator::class, $generator);
            foreach ($generator as $item) {
                $result[] = $item;
            }
        }

        $this->assertSame([1, 2, 3], $result);
    }

    public function testCastNothing(): void
    {
        $this->assertSame([1, 2, 3], take([1, 2, 3])->cast()->toList());
    }

    public function testCastIterator(): void
    {
        $this->assertSame([2, 4, 6], map(function () {
            yield 1;
            yield 2;
            yield 3;
        })->cast(function (int $a) {
            return $a * 2;
        })->toList());
    }

    public function testCastSeedValue(): void
    {
        $pipeline = new Standard();

        $this->assertSame([M_PI], $pipeline->cast(function () {
            return M_PI;
        })->toList());
    }

    public function testCastUnpack(): void
    {
        $pipeline = take([1, 2, 3]);

        $pipeline->cast(function (int $i) {
            yield $i;
            yield $i * $i;
        });

        $pipeline->unpack(function (int $a, int $b) {
            return $b - $a;
        });

        $this->assertSame([0, 2, 6], $pipeline->toList());
    }

    public function testCastPreservesKeys(): void
    {
        $this->assertSame([
            'a' => 2,
            'b' => 6,
        ], map(function () {
            yield 'a' => 1;
            yield 'b' => 2;
            yield 'b' => 3;
        })->cast(function (int $a) {
            return $a * 2;
        })->toAssoc());
    }

    public function testCastWithPrimedArrayAndZeroArgumentCallback(): void
    {
        $this->expectException(ArgumentCountError::class);
        $this->expectExceptionMessage('time() expects exactly 0 arguments, 1 given');

        take([1, 2])->cast(time(...))->toList();
    }

    public static function provideZeroArgCallbacks(): iterable
    {
        yield 'unprimed with userland closure' => [
            new Standard(),
            static fn() => M_PI,
            [M_PI],
        ];

        yield 'unprimed with internal first-class callable' => [
            new Standard(),
            pi(...),
            [M_PI],
        ];

        yield 'primed array with userland closure' => [
            take([1, 2]),
            static fn() => M_PI,
            [M_PI, M_PI],
        ];

        yield 'primed iterator with userland closure' => [
            take(new ArrayIterator([1, 2])),
            static fn() => M_PI,
            [M_PI, M_PI],
        ];

        yield 'primed array with internal first-class callable' => [
            take([1, 2]),
            pi(...),
            new ArgumentCountError('pi() expects exactly 0 arguments, 1 given'),
        ];

        yield 'primed iterator with internal first-class callable' => [
            take(new ArrayIterator([1, 2])),
            pi(...),
            new ArgumentCountError('pi() expects exactly 0 arguments, 1 given'),
        ];
    }

    /**
     * @param callable(): float $callback
     * @param list<float> $expected
     */
    #[DataProvider('provideZeroArgCallbacks')]
    public function testCastZeroArgCallback(Standard $pipeline, callable $callback, array|Throwable $expected): void
    {
        if ($expected instanceof Throwable) {
            $this->expectExceptionObject($expected);
        }

        $actual = $pipeline->cast($callback)->toList();

        $this->assertSame($expected, $actual, '0-argument callback should produce expected values on cast()');
    }
}
