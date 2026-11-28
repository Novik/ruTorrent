<?php

require_once(__DIR__ . '/TestCase.php');
require_once(__DIR__ . '/GetpluginsHarness.php');
require_once(__DIR__ . '/../../php/settings.php');

class TrackerStatusCapabilityTest extends TestCase
{
    private const COUNTERS = ['t.success_counter', 't.failed_counter', 't.success_time_last', 't.failed_time_last'];
    private const MESSAGES = ['t.error_message', 't.warning_message'];

    public function testTrackerStatusCommandsAdvertiseOnlyAvailableGetters()
    {
        $counters = self::COUNTERS;
        $all = array_merge($counters, self::MESSAGES);
        $this->assertEquals($counters, rTorrentSettings::getTrackerStatusCommands($counters));
        $this->assertEquals($all, rTorrentSettings::getTrackerStatusCommands($all));
        $this->assertEquals(
            array_merge($counters, ['t.warning_message']),
            rTorrentSettings::getTrackerStatusCommands(array_merge($counters, ['t.warning_message'])),
        );
        foreach ($counters as $missing) {
            $this->assertEquals([], rTorrentSettings::getTrackerStatusCommands(array_diff($all, [$missing])));
        }
        $this->assertEquals([], rTorrentSettings::getTrackerStatusCommands(null));
    }

    public function testBrowserBootstrapIncludesTrackerStatusCommandsFromTheDaemon()
    {
        $modern = array_merge(self::COUNTERS, self::MESSAGES);
        foreach ([
            'modern' => ['0.16.29', array_reverse($modern), $modern],
            'legacy' => ['0.9.8', self::COUNTERS, self::COUNTERS],
            // The getters and their safe marking arrived in one rtorrent commit,
            // so a listed getter is usable whatever version the build reports.
            'listed' => ['0.16.28', $modern, $modern],
            'absent' => ['0.16.29', [], []],
        ] as $case => [$version, $methods, $expected]) {
            $harness = new GetpluginsHarness('tracker-status');
            try {
                $harness->withRtorrent(1000, '1000 1001', $version, $methods);
                $output = $harness->run(['RU_TEMP_DIRECTORY' => $harness->directory('temp', 0700)]);
                $this->assertTrue(preg_match(
                    '/\btheWebUI\.systemInfo\.rTorrent\s*=\s*\{[^}]*?\btrackerStatusCommands\s*:\s*(\[[^\]]*\])/',
                    $output,
                    $found,
                ) === 1, 'The bootstrap emits trackerStatusCommands as an array for the ' . $case . ' case.');
                $this->assertTrue($expected === json_decode($found[1] ?? 'null'), 'Tracker getters for the ' . $case . ' case.');
            } finally {
                $harness->release();
            }
        }
    }
}
