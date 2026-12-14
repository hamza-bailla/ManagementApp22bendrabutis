<?php

declare(strict_types=1);

/**
 * Minimal e-mail sender without Composer.
 *  MAIL_DRIVER=smtp  sends through SMTP (Hostinger: smtp.hostinger.com, port 465, MAIL_ENCRYPTION=ssl).
 *  MAIL_DRIVER=log   writes the message to storage/logs/mail.log instead (local development only:
 *                    the log contains links and addresses, so never use it in production).
 */
final class Mailer
{
    /** @return bool true when the message was handed over successfully */
    public static function send(string $to, string $subject, string $textBody): bool
    {
        try {
            if (env('MAIL_DRIVER', 'log') === 'smtp') {
                self::sendSmtp($to, $subject, $textBody);
            } else {
                self::writeLog($to, $subject, $textBody);
            }
            return true;
        } catch (Throwable $exception) {
            // Log the failure without the recipient or body (no personal data in logs).
            error_log('Mail sending failed: ' . $exception->getMessage());
            return false;
        }
    }

    private static function writeLog(string $to, string $subject, string $body): void
    {
        $file = env('MAIL_LOG_FILE', dirname(__DIR__) . '/storage/logs/mail.log');
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0750, true);
        }
        $entry = sprintf("==== %s\nTo: %s\nSubject: %s\n\n%s\n\n", date('Y-m-d H:i:s'), $to, $subject, $body);
        file_put_contents($file, $entry, FILE_APPEND | LOCK_EX);
    }

    private static function sendSmtp(string $to, string $subject, string $body): void
    {
        $host = env('MAIL_HOST');
        $port = (int)env('MAIL_PORT', '465');
        $encryption = env('MAIL_ENCRYPTION', 'ssl');
        $from = env('MAIL_FROM_ADDRESS');
        $fromName = env('MAIL_FROM_NAME', '22 Bendra Būtis');
        if ($host === '' || $from === '') {
            throw new RuntimeException('MAIL_HOST and MAIL_FROM_ADDRESS must be set.');
        }
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Invalid recipient address.');
        }

        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $socket = stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]));
        if (!$socket) {
            throw new RuntimeException("SMTP connection failed: $errstr");
        }
        stream_set_timeout($socket, 15);

        $expect = static function (array $codes) use ($socket): string {
            $response = '';
            while (($line = fgets($socket, 515)) !== false) {
                $response .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            if (!in_array((int)substr($response, 0, 3), $codes, true)) {
                throw new RuntimeException('Unexpected SMTP reply: ' . trim(strtok($response, "\r\n")));
            }
            return $response;
        };
        $command = static function (string $line, array $codes) use ($socket, $expect): string {
            fwrite($socket, $line . "\r\n");
            return $expect($codes);
        };

        $expect([220]);
        $hostname = parse_url(appUrl(), PHP_URL_HOST) ?: 'localhost';
        $command('EHLO ' . $hostname, [250]);
        if ($encryption === 'tls') {
            $command('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new RuntimeException('STARTTLS failed.');
            }
            $command('EHLO ' . $hostname, [250]);
        }
        if (env('MAIL_USERNAME') !== '') {
            $command('AUTH LOGIN', [334]);
            $command(base64_encode(env('MAIL_USERNAME')), [334]);
            $command(base64_encode(env('MAIL_PASSWORD')), [235]);
        }
        $command('MAIL FROM:<' . $from . '>', [250]);
        $command('RCPT TO:<' . $to . '>', [250, 251]);
        $command('DATA', [354]);

        $headers = [
            'Date: ' . date('r'),
            'From: ' . self::encodeHeader($fromName) . ' <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: ' . self::encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $hostname . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $message = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body));
        $command($message . "\r\n.", [250]);
        $command('QUIT', [221]);
        fclose($socket);
    }

    private static function encodeHeader(string $value): string
    {
        $value = str_replace(["\r", "\n"], '', $value);
        return preg_match('/[^\x20-\x7E]/', $value) ? '=?UTF-8?B?' . base64_encode($value) . '?=' : $value;
    }
}
