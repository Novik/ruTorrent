<?php

require_once(__DIR__ . '/GetpluginsRtorrentResponder.php');

/**
 * A fake rTorrent whose shell reports a command-line PHP of its own.
 *
 * ruTorrent asks rTorrent which PHP it runs by sending CliPHP::PROBE_SCRIPT
 * through execute.capture. This daemon answers that one request with $probe,
 * the text the script would have printed on the rTorrent host, and every other
 * request as GetpluginsRtorrentResponder does. A null $probe leaves the probe
 * to that responder too, whose execute.capture answer is not a probe answer:
 * a daemon that cannot say.
 */
class CliPHPRtorrentResponder extends GetpluginsRtorrentResponder
{
    private $probe;

    public function __construct($probe, $uid = 1000, $gids = '1000 1001')
    {
        parent::__construct($uid, $gids);
        $this->probe = $probe;
    }

    public function __invoke($body, $methods = [])
    {
        $names = RtorrentProbeFixture::methodNames($body);
        if (($this->probe !== null) && ($names === ['execute.capture']) && (strpos($body, 'cliphp-path') !== false)) {
            return [$this->probe];
        }
        return parent::__invoke($body, $methods);
    }

    // What a probe of a PHP at $path that reports $version prints.
    public static function answer($path, $version)
    {
        return("cliphp-path=" . $path . "\ncliphp-rc=0\ncliphp-version=" . $version . "\n");
    }
}
