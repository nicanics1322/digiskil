<?php
/**
 * Minimal event dispatcher (a small Observer/Delegate implementation).
 *
 * This lets one action in the system -- e.g. a learner submitting a quiz --
 * broadcast a single event that any number of independent handlers can
 * react to, without the code that fires the event knowing what those
 * handlers do. Handlers can be ordinary named functions, class methods,
 * anonymous functions (closures), or arrow functions -- any PHP `callable`.
 *
 * Usage:
 *     $dispatcher = new EventDispatcher();
 *     $dispatcher->on('quiz_submitted', 'handle_update_progress');
 *     $dispatcher->on('quiz_submitted', function ($data) { ... });
 *     $messages = $dispatcher->fire('quiz_submitted', $eventData);
 *
 * fire() calls every handler registered for the event, in the order they
 * were registered, passing each one the same $data array (the "event
 * data"). Any handler that returns a non-null value has that value
 * collected into the array fire() returns -- used here so handlers can
 * report back a short message proving they ran, for console evidence.
 */
class EventDispatcher
{
    /** @var array<string, callable[]> */
    private array $listeners = [];

    // Registers a handler/callback for an event name.
    public function on(string $event, callable $handler): void
    {
        $this->listeners[$event][] = $handler;
    }

    // Fires an event: runs every registered handler with the given event
    // data, in registration order, and returns whatever messages they
    // chose to hand back.
    public function fire(string $event, array $data = []): array
    {
        $results = [];

        foreach ($this->listeners[$event] ?? [] as $handler) {
            $return = $handler($data);
            if ($return !== null) {
                $results[] = $return;
            }
        }

        return $results;
    }
}