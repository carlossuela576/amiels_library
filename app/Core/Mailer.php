<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Native mailer: "log" driver writes .eml files to storage/mail; "smtp" driver speaks SMTP
 * (STARTTLS / SSL / AUTH LOGIN) over a socket. No third-party dependency.
 */
final class Mailer
{
    public static function send(string $to, string $subject, string $textBody): bool
    {
        $cfg = Config::get('mail');
        if (!Settings::get('email_notifications_enabled', true)) {
            return false;
        }
        $fromName = (string) Settings::get('library_name', $cfg['from_name']);
        $headers = [
            'From' => self::encodeHeader($fromName) . ' <' . $cfg['from'] . '>',
            'To' => $to,
            'Subject' => self::encodeHeader($subject),
            'Date' => date(DATE_RFC2822),
            'Message-ID' => '<' . bin2hex(random_bytes(12)) . '@' . (parse_url(Config::get('app.url'), PHP_URL_HOST) ?: 'localhost') . '>',
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => '8bit',
        ];
        $raw = '';
        foreach ($headers as $k => $v) {
            $raw .= "$k: $v\r\n";
        }
        $raw .= "\r\n" . str_replace("\n", "\r\n", str_replace("\r\n", "\n", $textBody)) . "\r\n";

        try {
            if (($cfg['driver'] ?? 'log') === 'smtp' && $cfg['host'] !== '') {
                self::smtp($cfg, $to, $raw);
            } else {
                $file = STORAGE_PATH . '/mail/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.eml';
                file_put_contents($file, $raw);
            }
            return true;
        } catch (\Throwable $e) {
            Logger::error('Mail send failed', ['to' => $to, 'error' => $e->getMessage()]);
            return false;
        }
    }

    private static function encodeHeader(string $s): string
    {
        return preg_match('/[^\x20-\x7E]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s;
    }

    private static function smtp(array $cfg, string $to, string $raw): void
    {
        $host = ($cfg['encryption'] === 'ssl' ? 'ssl://' : '') . $cfg['host'];
        $fp = @stream_socket_client("$host:{$cfg['port']}", $errno, $errstr, 15);
        if (!$fp) {
            throw new \RuntimeException("SMTP connect failed: $errstr");
        }
        stream_set_timeout($fp, 15);
        $read = function () use ($fp): string {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') {
                    break;
                }
            }
            return $data;
        };
        $cmd = function (string $c, array $okCodes) use ($fp, $read): string {
            fwrite($fp, $c . "\r\n");
            $resp = $read();
            if (!in_array((int) substr($resp, 0, 3), $okCodes, true)) {
                throw new \RuntimeException('SMTP error: ' . trim($resp));
            }
            return $resp;
        };
        $read();
        $ehlo = 'EHLO ' . (gethostname() ?: 'localhost');
        $cmd($ehlo, [250]);
        if ($cfg['encryption'] === 'tls') {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                throw new \RuntimeException('STARTTLS failed');
            }
            $cmd($ehlo, [250]);
        }
        if ($cfg['username'] !== '') {
            $cmd('AUTH LOGIN', [334]);
            $cmd(base64_encode($cfg['username']), [334]);
            $cmd(base64_encode($cfg['password']), [235]);
        }
        $cmd('MAIL FROM:<' . $cfg['from'] . '>', [250]);
        $cmd('RCPT TO:<' . $to . '>', [250, 251]);
        $cmd('DATA', [354]);
        $cmd(preg_replace('/^\./m', '..', $raw) . "\r\n.", [250]);
        $cmd('QUIT', [221]);
        fclose($fp);
    }
}
