<?php

declare(strict_types=1);

namespace FirstlightUI\QuickControls\Console;

use FirstlightUI\QuickControls\Build\AndroidTiles;
use FirstlightUI\QuickControls\Build\IosControlsExtension;
use FirstlightUI\QuickControls\Control;
use Native\Mobile\Plugins\Commands\NativePluginHookCommand;
use Native\Mobile\Support\PlistDocument;
use RuntimeException;

/**
 * The post_compile hook. iOS draws controls in a WidgetKit extension with one ControlWidget per
 * control, and Android needs a tile service declared per control, so both are written from
 * config('quick-controls.controls') on every build. The native projects persist between builds,
 * so each run replaces its own earlier output.
 */
final class CompileQuickControlsCommand extends NativePluginHookCommand
{
    protected $signature = 'nativephp:quick-controls:compile';

    protected $description = 'Add the Quick Controls extension and tiles to the native project.';

    /** Compiled into both the app and the extension: the store and the press intents. */
    private const string SHARED_SOURCE = 'QuickControlsShared.swift';

    public function handle(): int
    {
        $controls = Control::all((array) config('quick-controls.controls', []));

        if ($this->isIos()) {
            $this->writeIos($controls);
            $this->components->twoColumnDetail('<fg=blue>Quick Controls</>', count($controls).' Control Center controls');
        } elseif ($this->isAndroid()) {
            $this->writeAndroid($controls);
            $this->components->twoColumnDetail('<fg=blue>Quick Controls</>', count($controls).' Quick Settings tiles');
        }

        return self::SUCCESS;
    }

    /**
     * @param  list<Control>  $controls
     */
    private function writeIos(array $controls): void
    {
        $build = $this->buildPath();
        $appId = $this->appId() !== '' ? $this->appId() : (string) config('nativephp.app_id');

        if ($appId === '') {
            throw new RuntimeException('quick-controls needs nativephp.app_id to name the iOS control extension.');
        }

        $ios = (array) config('quick-controls.ios', []);
        $suffix = is_string($ios['extension_suffix'] ?? null) && $ios['extension_suffix'] !== '' ? $ios['extension_suffix'] : 'quickcontrols';
        $profile = is_string($ios['provisioning_profile'] ?? null) ? $ios['provisioning_profile'] : null;
        $group = IosControlsExtension::appGroup($appId, is_string($ios['app_group'] ?? null) ? $ios['app_group'] : null);

        $sources = $build.'/'.IosControlsExtension::SOURCE_DIR;
        $pbxproj = $build.'/NativePHP.xcodeproj/project.pbxproj';
        $this->delete($sources);

        // A widget bundle needs at least one widget, so with no controls there is no extension.
        if ($controls === []) {
            file_put_contents($pbxproj, IosControlsExtension::strip($this->read($pbxproj)));

            return;
        }

        $this->ensureDirectory($sources);

        foreach ([...glob($this->pluginPath().'/resources/ios/Extension/*.swift') ?: [], $this->pluginPath().'/resources/ios/Sources/'.self::SHARED_SOURCE] as $file) {
            copy($file, $sources.'/'.basename($file));
        }

        file_put_contents($sources.'/'.IosControlsExtension::CONTROLS_SOURCE, IosControlsExtension::swift($controls));

        $plist = PlistDocument::fromXml('<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">'."\n"
            .'<plist version="1.0">'."\n<dict>\n</dict>\n</plist>\n");

        foreach (IosControlsExtension::infoPlist((string) config('app.name'), $group) as $key => $value) {
            $plist->set($key, $value);
        }

        file_put_contents($build.'/'.IosControlsExtension::INFO_PLIST, $plist->toXml());
        file_put_contents($build.'/'.IosControlsExtension::ENTITLEMENTS, IosControlsExtension::entitlements($group));

        $entitlements = $build.'/NativePHP/NativePHP.entitlements';
        $current = is_file($entitlements) ? $this->read($entitlements) : IosControlsExtension::entitlements($group);
        file_put_contents($entitlements, IosControlsExtension::appEntitlements($current, $group));

        // The device and simulator targets read separate plists. The app finds control state here.
        foreach (['/NativePHP/Info.plist', '/NativePHP-simulator-Info.plist'] as $relative) {
            if (is_file($build.$relative)) {
                $appPlist = PlistDocument::fromXml($this->read($build.$relative));
                $appPlist->set(IosControlsExtension::APP_GROUP_KEY, $group);
                file_put_contents($build.$relative, $appPlist->toXml());
            }
        }

        file_put_contents($pbxproj, IosControlsExtension::pbxproj(
            $this->read($pbxproj),
            IosControlsExtension::bundleId($appId, $suffix),
            $profile,
        ));
    }

    /**
     * @param  list<Control>  $controls
     */
    private function writeAndroid(array $controls): void
    {
        $res = $this->buildPath().'/app/src/main/res/drawable';
        $this->ensureDirectory($res);

        foreach (glob($this->pluginPath().'/resources/android/res/drawable/'.AndroidTiles::ICON_PREFIX.'*.xml') ?: [] as $icon) {
            copy($icon, $res.'/'.basename($icon));
        }

        $manifest = $this->buildPath().'/app/src/main/AndroidManifest.xml';
        file_put_contents($manifest, AndroidTiles::manifest($this->read($manifest), $controls));
    }

    private function read(string $path): string
    {
        $contents = is_file($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            throw new RuntimeException("quick-controls could not read {$path}.");
        }

        return $contents;
    }
}
