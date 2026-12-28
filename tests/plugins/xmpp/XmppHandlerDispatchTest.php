<?php

require_once(__DIR__ . '/../../php/TestCase.php');
require_once(__DIR__ . '/../../../plugins/xmpp/XMPPHP/XMPP.php');

// Feeds the real XML parser of XMPPHP_XMPP without a socket. send() is
// replaced to record what the client would write.
class XmppDispatchProbe extends XMPPHP_XMPP
{
    public $sent = [];

    public function send($msg, $timeout = null)
    {
        $this->sent[] = $msg;
        return strlen($msg);
    }

    public function feed($xml)
    {
        xml_parse($this->parser, $xml, false);
    }
}

// Receives the stanzas and events a handler is registered for.
class XmppDispatchRecorder
{
    public $calls = [];

    public function record($payload)
    {
        $this->calls[] = $payload;
    }
}

// XMLStream keeps each handler as an array of a method name and an object
// and calls the method by name when a stanza or event matches. These tests
// register each kind of handler -- XPath, namespace, id and event -- and
// check that it is called.
class XmppHandlerDispatchTest extends TestCase
{
    private const STREAM = "<stream:stream xmlns='jabber:client'"
        . " xmlns:stream='http://etherx.jabber.org/streams' id='s1' from='localhost' version='1.0'>";

    public function testStreamFeaturesStartAuthentication()
    {
        $probe = $this->newProbe();
        $probe->feed(self::STREAM . "<stream:features><mechanisms xmlns='urn:ietf:params:xml:ns:xmpp-sasl'>"
            . '<mechanism>PLAIN</mechanism></mechanisms></stream:features>');

        $this->assertEquals(1, count($probe->sent), 'the features stanza must be answered with one stanza');
        $this->assertTrue(
            strpos($probe->sent[0], "mechanism='PLAIN'") !== false,
            'the answer to the stream features must be a SASL PLAIN auth, got: ' . implode(' | ', $probe->sent),
        );
    }

    public function testNamespaceHandlerReceivesItsStanza()
    {
        $probe = $this->newProbe();
        $recorder = new XmppDispatchRecorder();
        $probe->addHandler('ping', 'urn:xmpp:ping', 'record', $recorder);
        $probe->feed(self::STREAM . "<ping xmlns='urn:xmpp:ping'/>");

        $this->assertEquals(1, count($recorder->calls), 'the namespace handler must be called once');
        $this->assertEquals('ping', $recorder->calls[0]->name, 'the handler must receive the stanza');
    }

    public function testIdHandlerReceivesItsReply()
    {
        $probe = $this->newProbe();
        $recorder = new XmppDispatchRecorder();
        $probe->addIdHandler('q1', 'record', $recorder);
        $probe->feed(self::STREAM . "<iq type='result' id='q1'/>");

        $this->assertEquals(1, count($recorder->calls), 'the id handler must be called once');
        $this->assertEquals('q1', $recorder->calls[0]->attrs['id'], 'the handler must receive the reply');
    }

    public function testEventHandlerReceivesItsPayload()
    {
        $probe = $this->newProbe();
        $recorder = new XmppDispatchRecorder();
        $probe->addEventHandler('custom', 'record', $recorder);
        $probe->event('custom', 'payload');

        $this->assertEquals(['payload'], $recorder->calls, 'the event handler must receive the payload');
    }

    private function newProbe()
    {
        return new XmppDispatchProbe('localhost', 5222, 'user', 'secret', 'rutorrent');
    }
}
