<?php

declare(strict_types=1);

namespace FirstlightUI\QuickControls\Build;

use FirstlightUI\QuickControls\Control;
use RuntimeException;

/**
 * Declares a Quick Settings tile service for each control in AndroidManifest.xml. Android needs a
 * service class per tile, so the plugin ships Control::MAX slot classes and declares only the ones
 * in use, with the control's id in meta-data. The manifest persists between builds, so the block
 * is replaced, never appended.
 */
final class AndroidTiles
{
    public const string SLOT_CLASS = 'dev.firstlightui.plugins.quick_controls.QuickControlTile';

    public const string ICON_PREFIX = 'quick_controls_';

    private const string MARKER = '<!-- firstlightui/quick-controls -->';

    /**
     * @param  list<Control>  $controls
     */
    public static function manifest(string $manifest, array $controls): string
    {
        $manifest = (string) preg_replace('/\n?[ \t]*'.preg_quote(self::MARKER, '/').'.*?'.preg_quote(self::MARKER, '/').'/s', '', $manifest);

        if ($controls === []) {
            return $manifest;
        }

        $attr = fn (string $value): string => htmlspecialchars($value, ENT_XML1 | ENT_QUOTES);
        $meta = fn (string $name, string $value): string => "\n                <meta-data android:name=\"{$name}\" android:value=\"{$attr($value)}\" />";

        $block = "\n        ".self::MARKER;

        foreach ($controls as $slot => $control) {
            $block .= "\n        <service"
                ."\n            android:name=\"".self::SLOT_CLASS.$slot.'"'
                ."\n            android:exported=\"true\""
                ."\n            android:label=\"{$attr($control->title)}\""
                ."\n            android:icon=\"@drawable/".self::ICON_PREFIX.$control->androidIcon.'"'
                ."\n            android:permission=\"android.permission.BIND_QUICK_SETTINGS_TILE\">"
                ."\n            <intent-filter>"
                ."\n                <action android:name=\"android.service.quicksettings.action.QS_TILE\" />"
                ."\n            </intent-filter>"
                .$meta('android.service.quicksettings.TOGGLEABLE_TILE', $control->toggle ? 'true' : 'false')
                .$meta('dev.firstlightui.quick_controls.id', $control->id)
                .$meta('dev.firstlightui.quick_controls.toggle', $control->toggle ? 'true' : 'false')
                .$meta('dev.firstlightui.quick_controls.unlock', $control->unlock ? 'true' : 'false')
                .($control->open !== null ? $meta('dev.firstlightui.quick_controls.open', $control->open) : '')
                .$meta('dev.firstlightui.quick_controls.runs', $control->action !== null ? 'true' : 'false')
                ."\n        </service>";
        }

        $block .= "\n        ".self::MARKER;
        $pattern = '/(\n?[ \t]*<\/application>)/';

        if (preg_match($pattern, $manifest) !== 1) {
            throw new RuntimeException('quick-controls could not find </application> in AndroidManifest.xml.');
        }

        return (string) preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $block).'$1', $manifest, 1);
    }
}
