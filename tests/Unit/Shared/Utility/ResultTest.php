<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Utility;

use App\Shared\Utility\Result;
use PHPUnit\Framework\TestCase;

final class ResultTest extends TestCase
{
    public function testSuccessSupportsNullScalarsAndObjects(): void
    {
        $nullResult = self::successAsGeneric(null);
        self::assertTrue($nullResult->isSuccess());
        self::assertFalse($nullResult->isFailure());
        self::assertNull($nullResult->value());
        self::assertNull($nullResult->valueOr('fallback'));

        $scalarResult = Result::success(42);
        self::assertSame(42, $scalarResult->value());
        self::assertSame(42, $scalarResult->valueOr(0));
        self::assertSame(42, $scalarResult->valueOrThrow());
    }

    public function testFailureSupportsNonThrowableAndThrowableErrors(): void
    {
        $failure = self::failureAsGeneric('invalid_code');
        self::assertFalse($failure->isSuccess());
        self::assertTrue($failure->isFailure());
        self::assertSame('invalid_code', $failure->error());
        self::assertSame('default', $failure->valueOr('default'));
    }

    public function testValueOnFailureThrowsLogicException(): void
    {
        $this->expectException(\LogicException::class);
        Result::failure('err')->value();
    }

    public function testErrorOnSuccessThrowsLogicException(): void
    {
        $this->expectException(\LogicException::class);
        Result::success('ok')->error();
    }

    public function testValueOrThrowRethrowsThrowableError(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('boom');
        Result::failure(new \DomainException('boom'))->valueOrThrow();
    }

    public function testValueOrThrowUsesCustomExceptionFactory(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Mapped: bad_input');
        Result::failure('bad_input')->valueOrThrow(
            static fn (string $code): \RuntimeException => new \RuntimeException('Mapped: '.$code),
        );
    }

    public function testValueOrThrowThrowsLogicExceptionForNonThrowableWithoutFactory(): void
    {
        $this->expectException(\LogicException::class);
        Result::failure('plain_error')->valueOrThrow();
    }

    public function testMapFlatMapMapErrorAndRecover(): void
    {
        $mapped = Result::success(10)
            ->map(static fn (int $n): int => $n * 2)
            ->flatMap(static fn (int $n): Result => Result::success($n + 5));

        self::assertTrue($mapped->isSuccess());
        self::assertSame(25, $mapped->value());

        // Short-circuit on failure
        $mapCalled = false;
        $flatMapCalled = false;
        $initialFailure = self::failureAsGeneric('initial_error');
        $failed = $initialFailure
            ->map(static function (mixed $v) use (&$mapCalled): mixed {
                $mapCalled = true;

                return $v;
            })
            ->flatMap(static function (mixed $v) use (&$flatMapCalled): Result {
                $flatMapCalled = true;

                return Result::success($v);
            })
            ->mapError(static fn (string $e): string => strtoupper($e));

        self::assertFalse($mapCalled);
        self::assertFalse($flatMapCalled);
        self::assertTrue($failed->isFailure());
        self::assertSame('INITIAL_ERROR', $failed->error());

        // mapError on success is a no-op
        $stillSuccess = Result::success('ok')->mapError(static fn (mixed $e): string => 'changed');
        self::assertTrue($stillSuccess->isSuccess());
        self::assertSame('ok', $stillSuccess->value());

        // recover turns failure into success and leaves success untouched
        $recovered = Result::failure('err')->recover(static fn (string $e): string => 'recovered:'.$e);
        self::assertTrue($recovered->isSuccess());
        self::assertSame('recovered:err', $recovered->value());

        $notRecovered = Result::success('original')->recover(static fn (mixed $e): string => 'fallback');
        self::assertSame('original', $notRecovered->value());
    }

    public function testMatchTapAndTapError(): void
    {
        $tappedValue = '';
        $tapErrorCalled = false;

        $outSuccess = Result::success('hello')
            ->tap(static function (string $v) use (&$tappedValue): void {
                $tappedValue = $v;
            })
            ->tapError(static function (mixed $e) use (&$tapErrorCalled): void {
                $tapErrorCalled = true;
            })
            ->match(
                onSuccess: static fn (string $v): string => strtoupper($v),
                onFailure: static fn (mixed $e): string => 'error',
            );

        self::assertSame('hello', $tappedValue);
        self::assertFalse($tapErrorCalled);
        self::assertSame('HELLO', $outSuccess);

        $tapCalled = false;
        $tappedError = '';
        $outFailure = Result::failure('oops')
            ->tap(static function (mixed $v) use (&$tapCalled): void {
                $tapCalled = true;
            })
            ->tapError(static function (string $e) use (&$tappedError): void {
                $tappedError = $e;
            })
            ->match(
                onSuccess: static fn (mixed $v): string => 'ok',
                onFailure: static fn (string $e): string => 'failed:'.$e,
            );

        self::assertFalse($tapCalled);
        self::assertSame('oops', $tappedError);
        self::assertSame('failed:oops', $outFailure);
    }

    public function testCombineAccumulatesAllErrorsOrReturnsAllValues(): void
    {
        $allSuccess = Result::combine([
            'a' => Result::success(1),
            'b' => Result::success(2),
        ]);

        self::assertTrue($allSuccess->isSuccess());
        self::assertSame(['a' => 1, 'b' => 2], $allSuccess->value());

        $withErrors = Result::combine([
            'email' => Result::failure('invalid_email'),
            'name' => Result::success('Alice'),
            'phone' => Result::failure('invalid_phone'),
        ]);

        self::assertTrue($withErrors->isFailure());
        self::assertSame([
            'email' => 'invalid_email',
            'phone' => 'invalid_phone',
        ], $withErrors->error());
    }

    /**
     * @return Result<mixed, never>
     */
    private static function successAsGeneric(mixed $value): Result
    {
        return Result::success($value);
    }

    /**
     * @return Result<mixed, string>
     */
    private static function failureAsGeneric(string $error): Result
    {
        return Result::failure($error);
    }
}
