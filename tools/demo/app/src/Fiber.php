<?php

namespace Castor\Demo;

/**
 * Starting a native fiber aborts PHP in WebAssembly. The build of the demo
 * replaces \Fiber by this class in the code of Castor: each callback runs until
 * its end, one after the other. The simulated processes end at once, so nothing
 * has to be suspended.
 */
final class Fiber
{
    private static ?self $current = null;

    private readonly \Closure $callback;
    private bool $started = false;
    private bool $terminated = false;
    private mixed $return = null;

    public function __construct(callable $callback)
    {
        $this->callback = $callback(...);
    }

    public static function getCurrent(): ?self
    {
        return self::$current;
    }

    public static function suspend(): void
    {
    }

    public function start(): void
    {
        $previous = self::$current;
        self::$current = $this;
        $this->started = true;

        try {
            $this->return = ($this->callback)();
        } finally {
            $this->terminated = true;
            self::$current = $previous;
        }
    }

    public function isStarted(): bool
    {
        return $this->started;
    }

    public function isSuspended(): bool
    {
        return false;
    }

    public function isTerminated(): bool
    {
        return $this->terminated;
    }

    public function getReturn(): mixed
    {
        return $this->return;
    }
}
