<?php
/**
 * Mail server for shop_test.py. Runs INSIDE the Magento container and delivers nothing: for every e-mail it writes
 * one line with the recipients to /tmp/dwb-mails.
 */
$server = stream_socket_server('tcp://127.0.0.1:1025') ?: exit(1);
while (true) {
    $client = stream_socket_accept($server, -1);
    fwrite($client, "220 test\r\n");
    $recipients = [];
    while (($line = fgets($client)) !== false) {
        $command = strtoupper(substr($line, 0, 4));
        if ($command === 'RCPT') {
            $recipients[] = preg_replace('/.*<(.*)>.*/s', '$1', $line);
        } elseif ($command === 'DATA') {
            fwrite($client, "354 go\r\n");
            while (rtrim((string) fgets($client)) !== '.');
            file_put_contents('/tmp/dwb-mails', json_encode($recipients) . "\n", FILE_APPEND);
            $recipients = [];
        }
        fwrite($client, $command === 'QUIT' ? "221 bye\r\n" : "250 ok\r\n");
        if ($command === 'QUIT') {
            break;
        }
    }
    fclose($client);
}
