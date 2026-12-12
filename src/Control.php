<?php

declare(strict_types=1);

namespace FirstlightUI\QuickControls;

use InvalidArgumentException;

/**
 * One control from config('quick-controls.controls'). Controls are compiled into the app: iOS
 * needs a ControlWidget for each one, and Android a TileService declared in the manifest.
 */
final readonly class Control
{
    public const int MAX = 5;

    public const array ANDROID_ICONS = ['power', 'schedule', 'play', 'check'];

    public function __construct(
        public string $id,
        public bool $toggle,
        public string $title,
        public ?string $action,
        public string $icon,
        public string $androidIcon,
        public bool $unlock,
        public ?string $open = null,
    ) {}

    /**
     * @param  array<mixed>  $controls
     * @return list<self>
     */
    public static function all(array $controls): array
    {
        if (count($controls) > self::MAX) {
            throw new InvalidArgumentException('Quick Controls supports at most '.self::MAX.' controls.');
        }

        $all = [];

        foreach ($controls as $id => $control) {
            $all[] = self::fromConfig((string) $id, is_array($control) ? $control : []);
        }

        return $all;
    }

    /**
     * @param  array<mixed>  $config
     */
    public static function fromConfig(string $id, array $config): self
    {
        if (preg_match('/^[a-z0-9]+(?:[.-][a-z0-9]+)*$/', $id) !== 1 || strlen($id) > 64) {
            throw new InvalidArgumentException("[{$id}] is not a valid control id: use lowercase letters, digits, dots and dashes.");
        }

        $type = $config['type'] ?? 'button';

        if (! in_array($type, ['toggle', 'button'], true)) {
            throw new InvalidArgumentException("Control [{$id}] has type [{$type}]: use toggle or button.");
        }

        $title = trim((string) ($config['title'] ?? ''));

        if ($title === '' || mb_strlen($title) > 40) {
            throw new InvalidArgumentException("Control [{$id}] needs a title of 1 to 40 characters.");
        }

        $open = $config['open'] ?? null;

        if ($open !== null && ($type === 'toggle' || ! is_string($open) || preg_match('#^/(?!/)\S{0,199}$#', $open) !== 1)) {
            throw new InvalidArgumentException("Control [{$id}] has open [".(is_string($open) ? $open : gettype($open)).']: use an app path starting with a single /, on a button.');
        }

        $action = $config['action'] ?? null;

        if ($action === null && $open !== null) {
            // A button that only opens the app.
        } elseif (! is_string($action) || $action === '') {
            throw new InvalidArgumentException("Control [{$id}] needs an action class, or an open path.");
        }

        $icon = (string) ($config['icon'] ?? ($type === 'toggle' ? 'power' : 'bolt.fill'));

        if (preg_match('/^[a-z0-9]+(?:\.[a-z0-9]+)*$/', $icon) !== 1) {
            throw new InvalidArgumentException("Control [{$id}] has icon [{$icon}]: use an SF Symbol name such as bolt.fill.");
        }

        $androidIcon = (string) ($config['android_icon'] ?? 'power');

        if (! in_array($androidIcon, self::ANDROID_ICONS, true)) {
            throw new InvalidArgumentException("Control [{$id}] has android_icon [{$androidIcon}]: use one of ".implode(', ', self::ANDROID_ICONS).'.');
        }

        return new self($id, $type === 'toggle', $title, $action, $icon, $androidIcon, (bool) ($config['unlock'] ?? false), $open);
    }
}
