<?php

declare(strict_types=1);

namespace FirstlightUI\QuickControls\Console;

use Carbon\CarbonImmutable;
use FirstlightUI\QuickControls\ControlPress;
use FirstlightUI\QuickControls\QuickControls;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Runs one control press. The native side calls it through NativePHP's in-app runtime, which it
 * boots in the background when the app is closed, and shows the state the result line carries.
 *
 * @internal
 */
final class RunControlCommand extends Command
{
    /** Starts the line the native side reads. */
    public const string RESULT_PREFIX = 'quick-controls-result:';

    // Options only: NativePHP's Runtime::artisan passes positional arguments by number.
    protected $signature = 'quick-controls:run {--control=} {--on=} {--id=} {--at=}';

    protected $description = 'Run a Control Center or Quick Settings press.';

    protected $hidden = true;

    public function handle(QuickControls $controls): int
    {
        $control = (string) $this->option('control');
        $on = (string) $this->option('on');
        $id = (string) $this->option('id');
        $at = (string) $this->option('at');

        if (preg_match('/^[a-z0-9.-]{1,64}$/', $control) !== 1 || ! in_array($on, ['', '0', '1'], true)
            || preg_match('/^[A-Fa-f0-9-]{1,64}$/', $id) !== 1 || preg_match('/^\d{1,15}$/', $at) !== 1) {
            return $this->result(['ran' => false, 'error' => 'invalid press']);
        }

        try {
            $state = $controls->run(new ControlPress(
                $id, $control, $on === '' ? null : $on === '1', CarbonImmutable::createFromTimestampMs((int) $at), false,
            ));
        } catch (Throwable $e) {
            report($e);

            return $this->result(['ran' => false, 'error' => 'the action failed']);
        }

        return $this->result(['ran' => true, 'state' => $state->toArray()]);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function result(array $result): int
    {
        // Quiet verbosity, so it prints even while NativePHP's queue worker has set the process quiet.
        $this->output->writeln(
            self::RESULT_PREFIX.json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            OutputInterface::VERBOSITY_QUIET,
        );

        return $result['ran'] === true ? self::SUCCESS : self::FAILURE;
    }
}
