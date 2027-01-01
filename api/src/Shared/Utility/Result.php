<?php

declare(strict_types=1);

namespace App\Shared\Utility;

/**
 * Sum type representing either a success (TValue) or a failure (TError).
 *
 * @template-covariant TValue
 * @template-covariant TError
 */
final readonly class Result
{
    /**
     * @param TValue|null $value
     * @param TError|null $error
     */
    private function __construct(
        private bool $isSuccess,
        private mixed $value,
        private mixed $error,
    ) {
    }

    /**
     * @template TSuccess
     *
     * @param TSuccess $value
     *
     * @return self<TSuccess, never>
     */
    public static function success(mixed $value): self
    {
        return new self(true, $value, null);
    }

    /**
     * @template TFailure
     *
     * @param TFailure $error
     *
     * @return self<never, TFailure>
     */
    public static function failure(mixed $error): self
    {
        return new self(false, null, $error);
    }

    public function isSuccess(): bool
    {
        return $this->isSuccess;
    }

    public function isFailure(): bool
    {
        return !$this->isSuccess;
    }

    /**
     * @return TValue
     *
     * @throws \LogicException
     */
    public function value(): mixed
    {
        if (!$this->isSuccess) {
            throw new \LogicException('Cannot get value from a failure Result.');
        }

        /** @var TValue $value */
        $value = $this->value;

        return $value;
    }

    /**
     * @return TError
     *
     * @throws \LogicException
     */
    public function error(): mixed
    {
        if ($this->isSuccess) {
            throw new \LogicException('Cannot get error from a success Result.');
        }

        /** @var TError $error */
        $error = $this->error;

        return $error;
    }

    /**
     * Returns the value or throws the error (if Throwable) or an exception built by the factory.
     *
     * @param (callable(TError): \Throwable)|null $exceptionFactory
     *
     * @return TValue
     */
    public function valueOrThrow(?callable $exceptionFactory = null): mixed
    {
        if ($this->isSuccess) {
            /** @var TValue $value */
            $value = $this->value;

            return $value;
        }

        if (null !== $exceptionFactory) {
            /** @var TError $error */
            $error = $this->error;
            throw $exceptionFactory($error);
        }

        if ($this->error instanceof \Throwable) {
            throw $this->error;
        }

        throw new \LogicException('Failure error is not Throwable; provide an $exceptionFactory.');
    }

    /**
     * @template TDefault
     *
     * @param TDefault $default
     *
     * @return TValue|TDefault
     */
    public function valueOr(mixed $default): mixed
    {
        if ($this->isSuccess) {
            /** @var TValue $value */
            $value = $this->value;

            return $value;
        }

        return $default;
    }

    /**
     * Transforms the success value (Functor).
     *
     * @template TNewValue
     *
     * @param callable(TValue): TNewValue $fn
     *
     * @return self<TNewValue, TError>
     */
    public function map(callable $fn): self
    {
        if (!$this->isSuccess) {
            /** @var TError $error */
            $error = $this->error;

            return self::failure($error);
        }

        /** @var TValue $value */
        $value = $this->value;

        return self::success($fn($value));
    }

    /**
     * Chains an operation returning a Result (Monad / bind).
     *
     * @template TNewValue
     * @template TNewError
     *
     * @param callable(TValue): self<TNewValue, TNewError> $fn
     *
     * @return self<TNewValue, TError|TNewError>
     */
    public function flatMap(callable $fn): self
    {
        if (!$this->isSuccess) {
            /** @var TError $error */
            $error = $this->error;

            return self::failure($error);
        }

        /** @var TValue $value */
        $value = $this->value;

        return $fn($value);
    }

    /**
     * Transforms the error value on failure.
     *
     * @template TNewError
     *
     * @param callable(TError): TNewError $fn
     *
     * @return self<TValue, TNewError>
     */
    public function mapError(callable $fn): self
    {
        if ($this->isSuccess) {
            /** @var TValue $value */
            $value = $this->value;

            return self::success($value);
        }

        /** @var TError $error */
        $error = $this->error;

        return self::failure($fn($error));
    }

    /**
     * Recovers from a failure by producing a fallback success value.
     *
     * @template TRecovered
     *
     * @param callable(TError): TRecovered $fn
     *
     * @return self<TValue|TRecovered, never>
     */
    public function recover(callable $fn): self
    {
        if ($this->isSuccess) {
            /** @var TValue $value */
            $value = $this->value;

            return self::success($value);
        }

        /** @var TError $error */
        $error = $this->error;

        return self::success($fn($error));
    }

    /**
     * Exhaustive pattern matching forcing both branches to be handled.
     *
     * @template TResult
     *
     * @param callable(TValue): TResult $onSuccess
     * @param callable(TError): TResult $onFailure
     *
     * @return TResult
     */
    public function match(callable $onSuccess, callable $onFailure): mixed
    {
        if ($this->isSuccess) {
            /** @var TValue $value */
            $value = $this->value;

            return $onSuccess($value);
        }

        /** @var TError $error */
        $error = $this->error;

        return $onFailure($error);
    }

    /**
     * Executes a side effect on success without altering the Result.
     *
     * @param callable(TValue): void $fn
     *
     * @return self<TValue, TError>
     */
    public function tap(callable $fn): self
    {
        if ($this->isSuccess) {
            /** @var TValue $value */
            $value = $this->value;
            $fn($value);
        }

        return $this;
    }

    /**
     * Executes a side effect on failure without altering the Result.
     *
     * @param callable(TError): void $fn
     *
     * @return self<TValue, TError>
     */
    public function tapError(callable $fn): self
    {
        if (!$this->isSuccess) {
            /** @var TError $error */
            $error = $this->error;
            $fn($error);
        }

        return $this;
    }

    /**
     * Combines multiple Results and accumulates ALL errors (Notification Pattern).
     *
     * @template K of array-key
     * @template V
     * @template E
     *
     * @param array<K, self<V, E>> $results
     *
     * @return self<array<K, V>, non-empty-array<K, E>>
     */
    public static function combine(array $results): self
    {
        $values = [];
        $errors = [];

        foreach ($results as $key => $result) {
            if ($result->isFailure()) {
                $errors[$key] = $result->error();
            } else {
                $values[$key] = $result->value();
            }
        }

        if ([] !== $errors) {
            return self::failure($errors);
        }

        return self::success($values);
    }
}
