<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Events;

/**
 * Keeps listeners and calls them.
 *
 * Listeners run in the order they were added.
 * A listener error is not caught: fix it.
 */
final class EventDispatcher
{
    /** @var array<string, list<callable(ChatEvent): void>> Listeners by event. */
    private array $listeners = [];

    /**
     * Add a listener for one event.
     *
     * @param  Event  $event  Moment to listen to.
     * @param  callable(ChatEvent): void  $listener  Called with the event.
     * @return self
     */
    public function on(Event $event, callable $listener): self
    {
        $this->listeners[$event->value][] = $listener;

        return $this;
    }

    /**
     * Add a listener for every event.
     *
     * @param  callable(ChatEvent): void  $listener  Called with each event.
     * @return self
     */
    public function onAll(callable $listener): self
    {
        foreach (Event::cases() as $event) {
            $this->on($event, $listener);
        }

        return $this;
    }

    /**
     * Call the listeners of an event.
     *
     * @param  ChatEvent  $event  Event to send.
     * @return void
     */
    public function emit(ChatEvent $event): void
    {
        foreach ($this->listeners[$event->event->value] ?? [] as $listener) {
            $listener($event);
        }
    }

    /**
     * Count listeners of an event.
     *
     * @param  Event  $event  Moment to check.
     * @return int
     */
    public function count(Event $event): int
    {
        return count($this->listeners[$event->value] ?? []);
    }

    /**
     * Remove listeners.
     *
     * @param  Event|null  $event  One event, null for all.
     * @return self
     */
    public function clear(?Event $event = null): self
    {
        if ($event === null) {
            $this->listeners = [];
        } else {
            unset($this->listeners[$event->value]);
        }

        return $this;
    }
}
