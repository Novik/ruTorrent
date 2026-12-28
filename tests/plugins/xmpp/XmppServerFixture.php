<?php

// A scripted XMPP server for one client connection, started by
// XmppHandlerDispatchTest as a child process. It listens on an ephemeral
// port on 127.0.0.1, prints "port N" once it is listening, and answers each
// stanza the client sends with what an RFC 6120 server sends back: stream
// features offering SASL PLAIN, SASL success, features offering resource
// binding, the bound JID, the session result. Every <message> the client
// sends is printed as "message TO BODY", and the stream close as "closed".
// It never offers STARTTLS, so the client stays on plain TCP.

$server = stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
if ($server === false) {
    fwrite(STDERR, "listen failed: $error\n");
    exit(1);
}
$name = stream_socket_get_name($server, false);
echo 'port ', substr($name, strrpos($name, ':') + 1), "\n";

$client = @stream_socket_accept($server, 20);
if ($client === false) {
    fwrite(STDERR, "no client connected\n");
    exit(1);
}

$header = "<?xml version='1.0'?><stream:stream xmlns='jabber:client'"
    . " xmlns:stream='http://etherx.jabber.org/streams' id='s1' from='localhost' version='1.0'>";
$buffer = '';
$streams = 0;
$deadline = time() + 20;
while (time() < $deadline) {
    $read = [$client];
    $write = $except = null;
    if (stream_select($read, $write, $except, 1) === 0) {
        continue;
    }
    $chunk = fread($client, 8192);
    if ($chunk === false || $chunk === '') {
        break;
    }
    $buffer .= $chunk;
    while (true) {
        if (preg_match('/^\s*<stream:stream[^>]*>/', $buffer, $m)) {
            $buffer = substr($buffer, strlen($m[0]));
            // The second stream on the connection is the one after SASL
            // success: it offers binding instead of authentication.
            fwrite($client, $header . ($streams++ > 0
                ? "<stream:features><bind xmlns='urn:ietf:params:xml:ns:xmpp-bind'/>"
                    . "<session xmlns='urn:ietf:params:xml:ns:xmpp-session'/></stream:features>"
                : "<stream:features><mechanisms xmlns='urn:ietf:params:xml:ns:xmpp-sasl'>"
                    . "<mechanism>PLAIN</mechanism></mechanisms></stream:features>"));
        } elseif (preg_match('#^\s*<auth\b[^>]*>[^<]*</auth>#', $buffer, $m)) {
            $buffer = substr($buffer, strlen($m[0]));
            fwrite($client, "<success xmlns='urn:ietf:params:xml:ns:xmpp-sasl'/>");
        } elseif (preg_match('#^\s*<iq\b[^>]*\bid=["\']([^"\']+)["\'][^>]*>(.*?)</iq>#s', $buffer, $m)) {
            $buffer = substr($buffer, strlen($m[0]));
            if (strpos($m[2], 'urn:ietf:params:xml:ns:xmpp-bind') !== false) {
                fwrite($client, "<iq type='result' id='{$m[1]}'><bind xmlns='urn:ietf:params:xml:ns:xmpp-bind'>"
                    . "<jid>user@localhost/rutorrent</jid></bind></iq>");
            } else {
                fwrite($client, "<iq type='result' id='{$m[1]}'/>");
            }
        } elseif (preg_match('#^\s*<presence\b[^>]*(/>|>.*?</presence>)#s', $buffer, $m)) {
            $buffer = substr($buffer, strlen($m[0]));
        } elseif (preg_match('#^\s*<message\b[^>]*\bto="([^"]*)"[^>]*>.*?<body>(.*?)</body>.*?</message>#s', $buffer, $m)) {
            $buffer = substr($buffer, strlen($m[0]));
            echo 'message ', $m[1], ' ', $m[2], "\n";
        } elseif (preg_match('#^\s*</stream:stream>#', $buffer, $m)) {
            fwrite($client, '</stream:stream>');
            echo "closed\n";
            fclose($client);
            exit(0);
        } else {
            break;
        }
    }
}
fwrite(STDERR, 'gave up with unparsed input: ' . $buffer . "\n");
exit(1);
