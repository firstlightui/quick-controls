<?php

declare(strict_types=1);

namespace FirstlightUI\QuickControls;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * PHP side of the quick-controls native plugin.
 *
 * Calls that reach the device return null or false without a native build.
 */
final class QuickControls
{
    /** @return list<Control> */
    public function controls(): array
    {
        return Control::all((array) config('quick-controls.controls', []));
    }

    public function control(string $id): Control
    {
        foreach ($this->controls() as $control) {
            if ($control->id === $id) {
                return $control;
            }
        }

        throw new InvalidArgumentException("No control [{$id}] in config/quick-controls.php.");
    }

    /** Change what a control shows, such as after the app changed what it controls. */
    public function set(string $id, ControlState $state): bool
    {
        $this->control($id);

        return $this->request('QuickControls.Set', ['id' => $id, 'state' => $state->toArray()]) !== null;
    }

    /** What the control shows now; off with no status until anything set it. */
    public function state(string $id): ?ControlState
    {
        $this->control($id);
        $state = $this->request('QuickControls.Get', ['id' => $id])['state'] ?? null;

        return is_array($state) ? ControlState::fromArray($state) : null;
    }

    /** Runs a press's action and returns the state the control should show next. */
    public function run(ControlPress $press): ControlState
    {
        $control = $this->control($press->control);

        if ($control->action === null) {
            return new ControlState(false);
        }

        if (! class_exists($control->action)) {
            throw new InvalidArgumentException("The action [{$control->action}] for control [{$control->id}] does not exist.");
        }

        $result = app($control->action)($press);

        return $result instanceof ControlState ? $result : new ControlState($press->on ?? false);
    }

    /**
     * Runs the presses that happened while PHP could not run, oldest first, and stores the state
     * each returns. Returns how many ran.
     */
    public function runQueuedPresses(): int
    {
        $queued = $this->request('QuickControls.TakeQueued')['presses'] ?? [];
        $ran = 0;

        foreach (is_array($queued) ? $queued : [] as $entry) {
            if (! is_array($entry) || ! is_string($entry['id'] ?? null) || ! is_string($entry['control'] ?? null) || ! is_numeric($entry['at'] ?? null)) {
                Log::warning('quick-controls dropped a malformed queued press.', ['entry' => $entry]);

                continue;
            }

            try {
                $state = $this->run(new ControlPress(
                    $entry['id'],
                    $entry['control'],
                    is_bool($entry['on'] ?? null) ? $entry['on'] : null,
                    CarbonImmutable::createFromTimestampMs((int) $entry['at']),
                    true,
                ));

                $this->set($entry['control'], $state);
                $ran++;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $ran;
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array<mixed>|null
     */
    private function request(string $method, array $parameters = []): ?array
    {
        if (! function_exists('nativephp_call')) {
            return null;
        }

        $response = nativephp_call($method, json_encode((object) $parameters, JSON_THROW_ON_ERROR));
        $decoded = $response === null ? null : json_decode($response, true);

        if (is_array($decoded) && ($decoded['status'] ?? null) === 'error') {
            Log::warning("{$method} failed: ".($decoded['message'] ?? 'unknown error'));

            return null;
        }

        return is_array($decoded) ? (is_array($decoded['data'] ?? null) ? $decoded['data'] : $decoded) : null;
    }
}
