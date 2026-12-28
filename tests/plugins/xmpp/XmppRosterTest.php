<?php

require_once(__DIR__ . '/../../php/TestCase.php');
require_once(__DIR__ . '/../../../plugins/xmpp/XMPPHP/XMPP.php');

// Calls roster_iq_handler() directly; no stanza reaches a socket.
class XmppRosterProbe extends XMPPHP_XMPP
{
    public function handleRoster($xml)
    {
        $this->roster_iq_handler($xml);
    }
}

// A roster result lists the account's contacts, and may list none.
class XmppRosterTest extends TestCase
{
    public function testAnEmptyRosterAddsNoContacts()
    {
        $probe = $this->newProbe();
        $probe->handleRoster($this->rosterResult([]));

        $this->assertTrue(!$probe->roster->isContact('friend@example.org'), 'an empty roster adds nobody');
    }

    public function testARosterItemBecomesAContact()
    {
        $probe = $this->newProbe();
        $item = new XMPPHP_XMLObj('item', 'jabber:iq:roster', ['jid' => 'friend@example.org', 'name' => 'Friend', 'subscription' => 'both']);
        $probe->handleRoster($this->rosterResult([$item]));

        $this->assertTrue($probe->roster->isContact('friend@example.org'), 'the listed contact is added');
    }

    private function rosterResult($items)
    {
        $query = new XMPPHP_XMLObj('query', 'jabber:iq:roster');
        $query->subs = $items;
        $iq = new XMPPHP_XMLObj('iq', 'jabber:client', ['type' => 'result', 'id' => '1']);
        $iq->subs[] = $query;

        return $iq;
    }

    private function newProbe()
    {
        return new XmppRosterProbe('example.org', 5222, 'user', 'secret', 'rutorrent');
    }
}
