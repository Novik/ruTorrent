<?php

require_once(dirname(dirname(__FILE__)) . "/parse.php");
require_once(dirname(__DIR__) . "/deadline-snoopy.php");
/**
 * Checks port status using Globalping.
 *
 * Returns 0 = unknown, 1 = closed, 2 = open.
 */
function check_port_globalping($ip, $port, $timeout, $deadline)
{
    $client = new CheckPortSnoopy($deadline, min($timeout, 5));

    $payload = json_encode([
        "target" => $ip,
        "type" => "ping",
        "measurementOptions" => [
            "protocol" => "TCP",
            "port" => (int) $port,
        ],
    ]);

    @$client->fetch(
        "https://api.globalping.io/v1/measurements",
        "POST",
        "application/json",
        $payload,
    );

    if ($client->status < 200 || $client->status >= 300) {
        error_log(
            "check_port: Globalping create failed for {$ip}. "
            . "Status: {$client->status}, Error: {$client->error}",
        );
        return 0;
    }

    $created = json_decode($client->results, true);
    if (!is_array($created) || empty($created["id"])) {
        error_log(
            "check_port: Invalid Globalping create response for {$ip}. "
            . "Response: " . substr($client->results, 0, 500),
        );
        return 0;
    }

    $id = $created["id"];
    // The poll window controls when a request can start. Each transfer uses the shared deadline.
    $pollDeadline = min($deadline, check_port_now() + 5);

    for ($poll = 0; $poll < 6; $poll++) {
        if ($poll > 0) {
            $remaining = $pollDeadline - check_port_now();
            if ($remaining <= 0) {
                break;
            }

            usleep((int) (min(0.5, $remaining) * 1000000));
        }

        if (check_port_now() >= $pollDeadline) {
            break;
        }

        @$client->fetch(
            "https://api.globalping.io/v1/measurements/"
            . rawurlencode($id),
        );

        if ($client->status != 200) {
            error_log(
                "check_port: Globalping poll failed for {$id}. "
                . "Status: {$client->status}, Error: {$client->error}",
            );
            return 0;
        }

        $result = json_decode($client->results, true);
        if (!is_array($result)) {
            return 0;
        }

        if (($result["status"] ?? "") === "in-progress") {
            continue;
        }

        if (($result["status"] ?? "") !== "finished") {
            return 0;
        }

        return check_port_parse_globalping(
            $result["results"][0]["result"]["rawOutput"] ?? "",
        );
    }

    return 0;
}
