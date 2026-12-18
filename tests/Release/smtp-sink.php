<?php

// An isolated test-only SMTP receiver. It never forwards mail.
$server = stream_socket_server('tcp://127.0.0.1:2526', $errno, $error);

if (! $server) {
    throw new RuntimeException("SMTP fixture could not bind: {$error}");
}

file_put_contents('/work/smtp-ready', 'ready');

while ($client = stream_socket_accept($server, 30)) {
    stream_set_timeout($client, 10);
    fwrite($client, "220 test.local ESMTP\r\n");
    $data = false;

    while (($raw = fgets($client)) !== false) {
        $line = rtrim($raw, "\r\n");

        if ($data) {
            if ($line === '.') {
                file_put_contents('/work/smtp-received', "accepted\n", FILE_APPEND);
                fwrite($client, "250 2.0.0 accepted\r\n");
                $data = false;
            }

            continue;
        }

        $verb = strtoupper(strtok($line, ' ') ?: '');
        fwrite($client, match ($verb) {
            'EHLO', 'HELO' => "250 test.local\r\n",
            'DATA' => "354 End with a dot\r\n",
            'QUIT' => "221 Bye\r\n",
            default => "250 OK\r\n",
        });
        $data = $verb === 'DATA';

        if ($verb === 'QUIT') {
            break;
        }
    }

    fclose($client);
}
