<?php

declare(strict_types=1);

namespace FirstlightUI\QuickControls;

use InvalidArgumentException;

/**
 * What a control shows: whether a toggle is on, and a short status line under its title.
 * The system draws controls with the app closed, so this is stored on the device.
 */
final readonly class ControlState
{
    public function __construct(public bool $on = false, public ?string $status = null)
    {
        if ($status !== null && (trim($status) === '' || mb_strlen($status) > 40)) {
            throw new InvalidArgumentException('A control status needs 1 to 40 characters.');
        }
    }

    public static function on(?string $status = null): self
    {
        return new self(true, $status);
    }

    public static function off(?string $status = null): self
    {
        return new self(false, $status);
    }

    /** @return array{on: bool, status: ?string} */
    public function toArray(): array
    {
        return ['on' => $this->on, 'status' => $this->status];
    }

    /** @param  array<mixed>  $state */
    public static function fromArray(array $state): self
    {
        $status = $state['status'] ?? null;

        return new self(($state['on'] ?? false) === true, is_string($status) && $status !== '' ? $status : null);
    }
}
