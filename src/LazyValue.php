<?php

declare(strict_types=1);

namespace Componenta\Config;

use Closure;
use Componenta\Config\Exception\ConfigResolutionException;
use Fiber;
use stdClass;
use WeakMap;

/**
 * Explicit lazily evaluated configuration value.
 *
 * Cached results are scoped to the context object passed to resolve(). A single
 * LazyValue can therefore be reused by filtered Config instances or different
 * ContainerValue instances without leaking a result from another context.
 */
final class LazyValue
{
    private readonly Closure $callback;

    private readonly object $mainExecution;

    /** @var WeakMap<object, array{mixed}>|null */
    private ?WeakMap $values = null;

    /** @var WeakMap<object, WeakMap<object, true>>|null */
    private ?WeakMap $resolving = null;

    public function __construct(callable $callback, public readonly bool $cache = true)
    {
        $this->callback = Closure::fromCallable($callback);
        $this->mainExecution = new stdClass();
    }

    public function __clone(): void
    {
        $this->mainExecution = new stdClass();
        $this->values = $this->values === null ? null : clone $this->values;
        $this->resolving = null;
    }

    public function resolve(Config|ContainerValue $context): mixed
    {
        $execution = Fiber::getCurrent() ?? $this->mainExecution;
        // Another Fiber can populate the cache while this callback is suspended.
        if (isset($this->resolving[$context][$execution])) {
            throw ConfigResolutionException::lazyValueCycle();
        }

        if ($this->cache && isset($this->values[$context])) {
            return $this->values[$context][0];
        }

        $resolving = $this->resolving ??= new WeakMap();
        /** @var WeakMap<object, true> $executions */
        $executions = $resolving[$context] ?? new WeakMap();
        $resolving[$context] = $executions;

        $executions[$execution] = true;
        try {
            $value = ($this->callback)($context);
            if ($this->cache) {
                $values = $this->values ??= new WeakMap();
                if (!isset($values[$context])) {
                    $values[$context] = [$value];
                }
            }
            return $value;
        } finally {
            unset($executions[$execution]);

            if (count($executions) === 0) {
                unset($resolving[$context]);
            }
        }
    }
}
