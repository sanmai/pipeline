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

namespace Tests\Pipeline\Inference;

use function dirname;

use Iterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

use function Pipeline\fromArray;

use Pipeline\Standard;

use function Pipeline\take;
use function preg_match;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;

use function str_contains;

use Tests\Pipeline\Fixtures\Foo;

/**
 *
 * @internal
 */
#[CoversNothing]
#[Group('integration')]
class TypeInferenceTest extends TestCase
{
    public function testExample(): void
    {
        $this->expectOutputString("2\n4\n6\n");

        $foos = take(['a' => 1, 'b' => 2, 'c' => 3])
            ->cast(fn(int $n): int => $n * 2)
            ->cast(fn(int $n): Foo => new Foo($n));

        foreach ($foos as $value) {
            echo $value->bar();
        }
    }

    public function testExample2(): void
    {
        $this->expectOutputString("2\n4\n6\n");

        $foos2 = take(['a' => 1, 'b' => 2, 'c' => 3]);
        $foos2->cast(fn(int $n): int => $n * 2);
        $foos2->cast(fn(int $n): Foo => new Foo($n));

        foreach ($foos2 as $value) {
            echo $value->bar();
        }
    }

    public function testExample3(): void
    {
        $this->expectOutputString("2\n4\n6\n");

        $fooKeys = take(['a' => 1, 'b' => 2, 'c' => 3]);
        $fooKeys->map(static fn(int $n) => yield new Foo($n * 2) => $n * 2);

        foreach ($fooKeys as $foo => $value) {
            echo $foo->bar();
        }
    }

    public function testExample4(): void
    {
        $this->expectOutputString("2\n3\n");

        $fooKVals = new Standard();
        $fooKVals->map(static fn() => yield new Foo(2) => new Foo(3));

        foreach ($fooKVals as $foo => $value) {
            echo $foo->bar();
            echo $value->bar();
        }
    }

    public function testExample5(): void
    {
        $reflection = new ReflectionClass(Foo::class);
        $constructor = $reflection->getConstructor();
        $this->assertNotNull($constructor);

        $result1 = take($constructor->getParameters())
            ->cast(function ($param) {
                return $param->getName();
            })
            ->toList();

        $this->assertSame(['n'], $result1);
    }

    public function testCollect(): void
    {
        $this->expectOutputString("2\n4\n2\n");

        $foos = take(['a' => 2, 'b' => 4])
            ->cast(fn(int $n): Foo => new Foo($n))
            ->collect();

        foreach ($foos as $foo) {
            echo $foo->bar();
        }

        echo take(['a' => 2, 'b' => 4])
            ->cast(fn(int $n): Foo => new Foo($n))
            ->collect(fn(array $foos): Foo => $foos[0])
            ->bar();
    }

    public function testExtractFixtureNamesFromTests(): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(dirname(__DIR__) . '/Fixtures', RecursiveDirectoryIterator::SKIP_DOTS)
        );

        /** @var Iterator<SplFileInfo> $iterator */
        $result = take($iterator)
            ->filter(fn(SplFileInfo $file) => 'php' === $file->getExtension())
            ->map(fn(SplFileInfo $file) => yield from $file->openFile('r'))
            ->filter(is_string(...))
            ->filter(fn(string $line) => str_contains($line, 'class'))
            ->cast(fn(string $line) => preg_match("#class (.+)\s#", $line, $matches) ? $matches[1] : null)
            ->filter(strict: true)
            ->map(fn(string $className) => yield $className => $className)
            ->toAssoc()
        ;

        /** @var array<string, string> $result */
        $this->assertArrayHasKey('Foo', $result);
        $this->assertSame('Foo', $result['Foo']);
    }

    public function testFromArrayValuesFoldAndReservoirInference(): void
    {
        $expectString = static fn(string $s): string => $s;
        $expectInt = static fn(int $i): int => $i;

        $fromArray = fromArray(['a' => new Foo(1), 'b' => new Foo(2)]);
        foreach ($fromArray as $key => $foo) {
            $this->assertNotEmpty($expectString($key));
            $this->assertNotEmpty($foo->bar());
        }

        $reindexed = fromArray(['a' => new Foo(1), 'b' => new Foo(2)])->values();
        foreach ($reindexed as $index => $foo) {
            $this->assertGreaterThanOrEqual(0, $expectInt($index));
            $this->assertNotEmpty($foo->bar());
        }

        $sum = fromArray([new Foo(2), new Foo(3)])
            ->fold(0, static fn(int $acc, Foo $foo): int => $acc + $foo->n);
        $this->assertSame(5, $expectInt($sum));

        $sample = fromArray([new Foo(1), new Foo(2)])
            ->reservoir(1, static fn(Foo $foo): int => $foo->n);
        $this->assertCount(1, $sample);
        $this->assertNotEmpty($sample[0]->bar());

        $windows = fromArray(['a' => new Foo(1), 'b' => new Foo(2), 'c' => new Foo(3)])->window(2);
        foreach ($windows as $index => $pair) {
            $this->assertGreaterThanOrEqual(0, $expectInt($index));
            $this->assertNotEmpty($pair[0]->bar());
        }
    }
}
