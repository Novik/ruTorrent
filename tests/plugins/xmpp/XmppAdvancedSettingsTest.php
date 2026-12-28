<?php

// With advanced settings on, set() takes the host, port and encryption from
// the request. A field the request leaves out keeps its default.

$_ENV['RU_PROFILE_PATH'] = sys_get_temp_dir() . '/rutorrent-xmpp-advanced-test-' . getmypid();

require_once(__DIR__ . '/../../php/TestCase.php');
require_once(__DIR__ . '/../../../plugins/xmpp/xmpp.php');

// set() re-registers the on-finished command and writes the cache file.
// Neither is what is under test.
class XmppAdvancedSettingsProbe extends rXmpp
{
    public function store()
    {
        return true;
    }
    public function setHandlers()
    {
        return true;
    }
}

class XmppAdvancedSettingsTest extends TestCase
{
    public function testFieldsLeftOutKeepTheirDefaults()
    {
        $xmpp = new XmppAdvancedSettingsProbe();
        $xmpp->set('advancedSettings=1&jabberJid=someone@jabber.example&jabberFor=nobody@jabber.example');

        $this->assertTrue($xmpp->useEncryption === 1, 'encryption stays on: ' . var_export($xmpp->useEncryption, true));
        $this->assertTrue($xmpp->jabberHost === '', 'the host stays unset: ' . var_export($xmpp->jabberHost, true));
        $this->assertTrue($xmpp->jabberPort === 5222, 'the port stays 5222: ' . var_export($xmpp->jabberPort, true));
    }

    public function testFieldsSentReplaceTheDefaults()
    {
        $xmpp = new XmppAdvancedSettingsProbe();
        $xmpp->set('advancedSettings=1&useEncryption=0&jabberHost=xmpp.example&jabberPort=5223'
            . '&jabberJid=someone@jabber.example&jabberFor=nobody@jabber.example');

        $this->assertTrue($xmpp->useEncryption === '0', 'encryption is what was sent: ' . var_export($xmpp->useEncryption, true));
        $this->assertTrue($xmpp->jabberHost === 'xmpp.example', 'the host is what was sent');
        $this->assertTrue($xmpp->jabberPort === '5223', 'the port is what was sent');
    }
}
