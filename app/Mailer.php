<?php
// app/Mailer.php - minimal SMTP mailer (no dependencies)
class Mailer {
    private array $cfg;
    public function __construct(array $smtpCfg) { $this->cfg = $smtpCfg; }

    public function send(string $subject, string $body, ?array $to = null): array {
        return $this->deliver($subject, $body, [
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: 8bit',
        ], $to);
    }

    public function sendHtml(string $subject, string $html, string $plain, ?array $to = null): array {
        $boundary = '----=_Part_' . bin2hex(random_bytes(8));
        $body = "--{$boundary}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $this->normalizeBody($plain) . "\r\n"
            . "--{$boundary}\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: 8bit\r\n\r\n"
            . $this->normalizeBody($html) . "\r\n"
            . "--{$boundary}--";
        return $this->deliver($subject, $body, [
            'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        ], $to);
    }

    private function deliver(string $subject, string $body, array $contentHeaders, ?array $to): array {
        $to = $to ?? ($this->cfg['to'] ?? []);
        if (empty($to)) return ['ok' => false, 'error' => 'No recipients configured'];
        $host = $this->cfg['host'] ?? '';
        $port = (int)($this->cfg['port'] ?? 587);
        $enc  = strtolower($this->cfg['encryption'] ?? 'tls');
        $user = $this->cfg['username'] ?? '';
        $pass = $this->cfg['password'] ?? '';
        $from = $this->cfg['from_email'] ?? $user;
        $fromName = $this->cfg['from_name'] ?? 'Monitor';
        $timeout = (int)($this->cfg['timeout'] ?? 15);

        $remote = ($enc === 'ssl') ? "ssl://{$host}:{$port}" : "{$host}:{$port}";
        $fp = @stream_socket_client($remote, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
        if (!$fp) return ['ok' => false, 'error' => "Connect failed: $errstr ($errno)"];
        stream_set_timeout($fp, $timeout);
        $read = function() use ($fp) {
            $data = '';
            while (($line = fgets($fp, 515)) !== false) {
                $data .= $line;
                if (isset($line[3]) && $line[3] === ' ') break; // last line
            }
            return $data;
        };
        $cmd = function($c, $expect = null) use ($fp, $read) {
            if ($c !== null) { fwrite($fp, $c . "\r\n"); }
            $resp = $read();
            if ($expect !== null) {
                $code = substr($resp, 0, 3);
                if (!in_array($code, (array)$expect, true)) {
                    throw new RuntimeException("SMTP unexpected response to '{$c}': {$resp}");
                }
            }
            return $resp;
        };
        try {
            $banner = $read();
            if (substr($banner, 0, 3) !== '220') throw new RuntimeException("Bad banner: $banner");
            $domain = $this->cfg['helo'] ?? (gethostname() ?: 'localhost');
            $cmd("EHLO {$domain}", ['250']);
            if ($enc === 'tls') {
                $cmd("STARTTLS", ['220']);
                $crypto = stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
                if ($crypto !== true) throw new RuntimeException("STARTTLS failed");
                $cmd("EHLO {$domain}", ['250']);
            }
            if ($user !== '') {
                $cmd("AUTH LOGIN", ['334']);
                $cmd(base64_encode($user), ['334']);
                $cmd(base64_encode($pass), ['235']);
            }
            $cmd("MAIL FROM:<{$from}>", ['250']);
            foreach ($to as $rcpt) {
                $cmd("RCPT TO:<{$rcpt}>", ['250','251']);
            }
            $cmd("DATA", ['354']);
            $headers = [];
            $headers[] = "From: " . $this->formatAddr($from, $fromName);
            $headers[] = "To: " . implode(', ', $to);
            $headers[] = "Subject: " . $this->encodeHeader($subject);
            $headers[] = "Date: " . date('r');
            $headers[] = "MIME-Version: 1.0";
            foreach ($contentHeaders as $h) $headers[] = $h;
            $headers[] = "X-Mailer: CompteurPointeuseMonitor";
            $msg = implode("\r\n", $headers) . "\r\n\r\n" . $this->normalizeBody($body);
            // dot-stuffing
            $msg = str_replace("\n.", "\n..", str_replace("\r\n", "\n", $msg));
            $msg = str_replace("\n", "\r\n", $msg);
            fwrite($fp, $msg . "\r\n.\r\n");
            $resp = $read();
            if (substr($resp, 0, 3) !== '250') throw new RuntimeException("DATA not accepted: $resp");
            $cmd("QUIT", ['221', '250']);
            fclose($fp);
            return ['ok' => true];
        } catch (Throwable $e) {
            @fwrite($fp, "QUIT\r\n");
            @fclose($fp);
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    private function formatAddr(string $email, string $name): string {
        $name = trim(str_replace(['"', "\r", "\n"], '', $name));
        return $name !== '' ? "=?UTF-8?B?".base64_encode($name)."?= <{$email}>" : "<{$email}>";
    }
    private function encodeHeader(string $s): string {
        if (preg_match('/[^\x20-\x7E]/', $s)) return '=?UTF-8?B?'.base64_encode($s).'?=';
        return $s;
    }
    private function normalizeBody(string $b): string {
        $b = str_replace(["\r\n", "\r"], "\n", $b);
        return str_replace("\n", "\r\n", $b);
    }
}
