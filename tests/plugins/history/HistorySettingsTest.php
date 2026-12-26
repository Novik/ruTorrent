<?php

// Settings in history.dat: the defaults, what load() fills in for a file
// written before a setting existed, and what reaches the browser. The profile
// is a directory of this file's own, set before config.php reads it.
$historyProfile = sys_get_temp_dir() . '/history-settings-' . getmypid();
@mkdir($historyProfile . '/settings', 0777, true);
$_ENV['RU_PROFILE_PATH'] = $historyProfile;
require_once(__DIR__ . '/../../../plugins/history/history.php');

function historySettingsAssertSame($expected, $actual, $message)
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            $message . '; expected ' . var_export($expected, true)
            . ', got ' . var_export($actual, true),
        );
    }
}

// Writes history.dat the way rCache::set() does, with $log as the stored
// settings, so a file from any earlier version can be planted.
function historySettingsPlant($log)
{
    $old = new rHistory();
    $old->log = $log;
    historySettingsAssertSame(true, $old->store(), 'the planted file is written');
}

function historySettingsReset()
{
    @unlink(FileUtil::getSettingsPath() . '/history.dat');
}

$historyBeforePushbullet = [
    'addition' => 1, 'finish' => 0, 'deletion' => 1, 'limit' => 120,
];
$historyBeforeDesktopSwitch = $historyBeforePushbullet + [
    'autoclose' => 0, 'closeinterval' => 9,
    'pushbullet_enabled' => 1, 'pushbullet_addition' => 1, 'pushbullet_finish' => 0,
    'pushbullet_deletion' => 0, 'pushbullet_key' => 'k',
];

$tests = [
    'a new install has desktop notifications switched on' => function (): void {
        historySettingsReset();
        historySettingsAssertSame(1, rHistory::load()->log['desktop_enabled'] ?? null, 'the default');
    },

    'a history.dat from before the switch loads with it on and keeps the rest' => function () use ($historyBeforeDesktopSwitch): void {
        historySettingsReset();
        historySettingsPlant($historyBeforeDesktopSwitch);
        $log = rHistory::load()->log;
        historySettingsAssertSame(1, $log['desktop_enabled'] ?? null, 'the missing switch is filled in');
        foreach ($historyBeforeDesktopSwitch as $key => $value) {
            historySettingsAssertSame($value, $log[$key], "the stored {$key} is kept");
        }
    },

    'a history.dat older than auto-close and PushBullet gets every default' => function () use ($historyBeforePushbullet): void {
        historySettingsReset();
        historySettingsPlant($historyBeforePushbullet);
        $log = rHistory::load()->log;
        historySettingsAssertSame(1, $log['desktop_enabled'] ?? null, 'desktop switch');
        historySettingsAssertSame(1, $log['autoclose'], 'auto-close');
        historySettingsAssertSame(5, $log['closeinterval'], 'close interval');
        historySettingsAssertSame(0, $log['pushbullet_enabled'], 'PushBullet');
        historySettingsAssertSame(120, $log['limit'], 'the stored limit is kept');
    },

    'switched off is stored, read back and sent to the browser as off' => function () use ($historyBeforeDesktopSwitch): void {
        historySettingsReset();
        historySettingsPlant($historyBeforeDesktopSwitch + ['desktop_enabled' => 0]);
        $loaded = rHistory::load();
        historySettingsAssertSame(0, $loaded->log['desktop_enabled'], 'the stored value wins over the default');
        $script = $loaded->get();
        historySettingsAssertSame(
            1,
            preg_match('/^theWebUI\.history = \{.*"desktop_enabled":0(?=[,}]).*\};$/', $script),
            'the page receives it: ' . $script,
        );
    },
];

$failures = 0;
foreach ($tests as $name => $callback) {
    try {
        $callback();
        echo "ok - {$name}\n";
    } catch (Throwable $error) {
        $failures++;
        echo "not ok - {$name}\n";
        echo '  ' . get_class($error) . ': ' . $error->getMessage() . "\n";
    }
}
historySettingsReset();
@unlink(FileUtil::getSettingsPath() . '/history.dat.lock');
@rmdir(FileUtil::getSettingsPath());
@rmdir($historyProfile);
echo count($tests) . ' tests, ' . $failures . " failures\n";
exit($failures === 0 ? 0 : 1);
