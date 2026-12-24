<?php
// app/ZKTecoClient.php
// Minimal ZKTeco attendance client (TCP). Best-effort for pulling attendance logs.
// Protocol reference: common ZK protocol (CMD 1000+). This is intentionally compact.

class ZKTecoClient {
    private string $ip;
    private int $port;
    private int $timeout;
    private $sock = null;
    private int $sessionId = 0;
    private int $replyId = 0;
    private bool $smallPackets = false;

    const CMD_GET_TIME = 201;
    const CMD_SET_TIME = 202;
    const CMD_CONNECT = 1000;
    const CMD_EXIT = 1001;
    const CMD_ENABLEDEVICE = 1002;
    const CMD_DISABLEDEVICE = 1003;
    const CMD_ATTLOG_RRQ = 13;
    const CMD_REG_EVENT = 500; // not used
    const CMD_USERTEMP_RRQ = 9;
    const USHRT_MAX = 65535;

    public function __construct(string $ip, int $port = 4370, int $timeout = 5) {
        $this->ip = $ip;
        $this->port = $port;
        $this->timeout = $timeout;
    }

    public function useSmallPackets(bool $on = true): void {
        $this->smallPackets = $on;
    }

    public function connect(): bool {
        $this->sock = @fsockopen($this->ip, $this->port, $errno, $errstr, $this->timeout);
        if (!$this->sock) { $this->lastError = "fsockopen: $errstr ($errno)"; return false; }
        stream_set_timeout($this->sock, $this->timeout);
        $this->sessionId = 0;
        $this->replyId = 0;
        $pkt = $this->createHeader(self::CMD_CONNECT, '', $this->sessionId, $this->replyId);
        if (!$this->send($pkt)) return false;
        $res = $this->smallPackets ? $this->recvSmall() : $this->recv();
        if (!$res || !$res['ok']) { $this->lastError = 'connect reply failed'; return false; }
        $this->sessionId = $res['session_id'];
        $this->replyId = $res['reply_id'];
        // disable device during read (best effort)
        $this->command(self::CMD_DISABLEDEVICE, '');
        return true;
    }

    public string $lastError = '';

    public function disconnect(): void {
        if ($this->sock) {
            try { $this->command(self::CMD_EXIT, ''); } catch (Throwable $e) {}
            @fclose($this->sock);
            $this->sock = null;
        }
    }

    public function enableDevice(): void {
        $this->command(self::CMD_ENABLEDEVICE, '');
    }

    private function send(string $buf): bool {
        $len = @fwrite($this->sock, $buf, strlen($buf));
        return $len !== false && $len > 0;
    }

    private function recv(int $max = 65535): ?array {
        $data = '';
        $header = @fread($this->sock, 8);
        if ($header === false || strlen($header) < 8) return null;
        $data .= $header;
        $h = unpack('vcommand/vchksum/vsession_id/vreply_id', substr($header, 0, 8));
        // read available payload (may be large). For attendance, device may send in chunks.
        // First read may contain size info; we'll read what's available.
        stream_set_blocking($this->sock, true);
        $meta = stream_get_meta_data($this->sock);
        // Read rest in a loop with small timeout
        $payload = '';
        $start = microtime(true);
        while ((microtime(true) - $start) < $this->timeout) {
            $chunk = @fread($this->sock, 8192);
            if ($chunk === false || $chunk === '') {
                $info = stream_get_meta_data($this->sock);
                if (!empty($info['timed_out'])) break;
                // no more data now
                if ($payload !== '') break;
                usleep(50000);
                continue;
            }
            $payload .= $chunk;
            // if we got enough for a small response, break early
            $info = stream_get_meta_data($this->sock);
            if (isset($info['unread_bytes']) && (int)$info['unread_bytes'] === 0) break;
            if (strlen($payload) > 2 * 1024 * 1024) break; // safety cap
        }
        $full = $header . $payload;
        $cmd = $h['command'];
        $ok = ($cmd === 2000 || $cmd === 1500 || $cmd === 500); // CMD_ACK_OK / CMD_PREPARE_DATA / CMD_DATA
        return [
            'ok' => $ok,
            'command' => $cmd,
            'session_id' => $h['session_id'],
            'reply_id' => $h['reply_id'],
            'payload' => $payload,
            'raw' => $full,
        ];
    }

    private function recvSmall(): ?array {
        $header = '';
        $deadline = microtime(true) + max($this->timeout, 2);
        while (strlen($header) < 8 && microtime(true) < $deadline) {
            $read = [$this->sock]; $write = null; $except = null;
            $sel = @stream_select($read, $write, $except, 0, 200000);
            if ($sel === false) break;
            if ($sel === 0) continue;
            $chunk = @fread($this->sock, 8 - strlen($header));
            if ($chunk === false || $chunk === '') break;
            $header .= $chunk;
        }
        if (strlen($header) < 8) return null;
        $h = unpack('vcommand/vchksum/vsession_id/vreply_id', $header);
        $payload = '';
        $idleDeadline = microtime(true) + 0.25;
        while (microtime(true) < $idleDeadline) {
            $read = [$this->sock]; $write = null; $except = null;
            $sel = @stream_select($read, $write, $except, 0, 60000);
            if ($sel === false || $sel === 0) break;
            $chunk = @fread($this->sock, 1024);
            if ($chunk === false || $chunk === '') break;
            $payload .= $chunk;
            if (strlen($payload) >= 4 && $h['command'] !== 1500) break;
        }
        return [
            'ok' => ($h['command'] === 2000 || $h['command'] === 1500 || $h['command'] === 500),
            'command' => $h['command'],
            'session_id' => $h['session_id'],
            'reply_id' => $h['reply_id'],
            'payload' => $payload,
            'raw' => $header . $payload,
        ];
    }

    private function command(int $command, string $commandString = ''): ?array {
        $pkt = $this->createHeader($command, $commandString, $this->sessionId, $this->replyId);
        if (!$this->send($pkt)) return null;
        $res = $this->smallPackets ? $this->recvSmall() : $this->recv();
        if ($res) {
            $this->sessionId = $res['session_id'];
            if ($res['reply_id'] !== null) $this->replyId = $res['reply_id'];
            $this->replyId++;
            if ($this->replyId > self::USHRT_MAX) $this->replyId = 0;
        }
        return $res;
    }

    private function createHeader(int $command, string $commandString, int $sessionId, int $replyId): string {
        $buf = pack('vvv', $command, 0, $sessionId) . pack('v', $replyId) . $commandString;
        $len8 = intdiv(strlen($buf) + 8, 4) * 4 + ( (strlen($buf)+8) % 4 ? 4 : 0); // not quite; easier standard
        // Proper checksum per ZK protocol
        $buf = pack('v', $command) . pack('v', 0) . pack('v', $sessionId) . pack('v', $replyId) . $commandString;
        $chksum = 0;
        $i = 0;
        $len = strlen($buf);
        while ($i < $len - 1) {
            $u = unpack('v', substr($buf, $i, 2))[1];
            $chksum += $u;
            if ($chksum > self::USHRT_MAX) $chksum = ($chksum & 0xFFFF) - 1; // wrap like common impl
            $i += 2;
        }
        if ($i < $len) {
            $chksum += ord($buf[$len-1]);
        }
        while ($chksum > self::USHRT_MAX) $chksum = ($chksum & 0xFFFF) - 1;
        $chksum = ~$chksum & 0xFFFF;
        $replyIdPacked = pack('v', $replyId);
        $buf = pack('v', $command) . pack('v', $chksum) . pack('v', $sessionId) . $replyIdPacked . $commandString;
        return $buf;
    }

    public static function encodeTimeValue(DateTimeInterface $dt): int {
        $y = ((int)$dt->format('Y')) % 100;
        $m = (int)$dt->format('n');
        $d = (int)$dt->format('j');
        $h = (int)$dt->format('G');
        $i = (int)$dt->format('i');
        $s = (int)$dt->format('s');
        return (($y * 12 * 31 + ($m - 1) * 31 + $d - 1) * 86400) + (($h * 60 + $i) * 60 + $s);
    }

    public static function decodeTimeValue(int $t): ?string {
        if ($t < 0 || $t > 4000000000) return null;
        $sec = $t % 60; $t = intdiv($t, 60);
        $min = $t % 60; $t = intdiv($t, 60);
        $hour = $t % 24; $t = intdiv($t, 24);
        $day = ($t % 31) + 1; $t = intdiv($t, 31);
        $month = ($t % 12) + 1; $t = intdiv($t, 12);
        $year = $t + 2000;
        if ($year < 2000 || $year > 2099 || $month < 1 || $month > 12 || $day < 1 || $day > 31) return null;
        return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $min, $sec);
    }

    public function getDeviceTime(): array {
        $res = $this->command(self::CMD_GET_TIME, '');
        if (!$res || empty($res['ok'])) {
            return ['ok'=>false, 'error'=>($res['command'] ?? 0) === 2001 ? 'device rejected CMD_GET_TIME' : 'no time reply'];
        }
        $payload = $res['payload'] ?? '';
        if (strlen($payload) < 4) return ['ok'=>false, 'error'=>'short time reply'];
        $value = unpack('V', substr($payload, 0, 4))[1];
        $time = self::decodeTimeValue($value);
        if ($time === null) return ['ok'=>false, 'error'=>'invalid device time'];
        return ['ok'=>true, 'device_time'=>$time, 'value'=>$value];
    }

    public function setDeviceTime(DateTimeInterface $dt): array {
        $value = self::encodeTimeValue($dt);
        $res = $this->command(self::CMD_SET_TIME, pack('V', $value));
        if (!$res || empty($res['ok'])) {
            return ['ok'=>false, 'error'=>($res['command'] ?? 0) === 2001 ? 'device rejected CMD_SET_TIME' : 'no set-time reply'];
        }
        return ['ok'=>true, 'system_time'=>$dt->format('Y-m-d H:i:s'), 'value'=>$value];
    }

    public function getAttendance(): array {
        // Request attendance logs
        $res = $this->command(self::CMD_ATTLOG_RRQ, '');
        if (!$res) return ['ok'=>false,'error'=>'no response','logs'=>[]];
        // Response may be CMD_PREPARE_DATA (1500) with size, followed by data packets,
        // or CMD_ACK_OK with small data, or CMD_DATA directly.
        $data = '';
        if ($res['command'] === 1500) {
            // prepare data: first 4/8 bytes of payload = size
            $payload = $res['payload'];
            $size = 0;
            if (strlen($payload) >= 4) $size = unpack('V', substr($payload, 0, 4))[1];
            // read remaining data
            $data = $this->readDataStream($size);
        } elseif ($res['command'] === 2000) {
            // small payload directly
            $data = $res['payload'];
            // sometimes more follows
            $extra = $this->readDataStream(0);
            if ($extra !== '') $data .= $extra;
        } elseif ($res['command'] === 500) { // data
            $data = $res['payload'];
            $extra = $this->readDataStream(0);
            if ($extra !== '') $data .= $extra;
        } else {
            return ['ok'=>false,'error'=>'unexpected command '.$res['command'],'logs'=>[]];
        }

        $logs = $this->parseAttendance($data);
        return ['ok'=>true,'logs'=>$logs,'raw_size'=>strlen($data)];
    }

    private function readDataStream(int $expectedSize): string {
        $buf = '';
        $start = microtime(true);
        $maxTime = max($this->timeout, 10);
        while ((microtime(true) - $start) < $maxTime) {
            $chunk = @fread($this->sock, 8192);
            if ($chunk === false || $chunk === '') {
                $info = stream_get_meta_data($this->sock);
                if (!empty($info['timed_out'])) break;
                if ($buf !== '' && ($expectedSize <= 0 || strlen($buf) >= $expectedSize)) break;
                usleep(50000);
                continue;
            }
            $buf .= $chunk;
            if ($expectedSize > 0 && strlen($buf) >= $expectedSize + 16) break; // +headers
            $info = stream_get_meta_data($this->sock);
            if (isset($info['unread_bytes']) && (int)$info['unread_bytes'] === 0 && $expectedSize > 0 && strlen($buf) >= $expectedSize) break;
        }
        return $buf;
    }

    private function parseAttendance(string $data): array {
        $logs = [];
        if ($data === '') return $logs;
        // Data may be prefixed by TCP packet headers (8 bytes) in chunks; need to strip.
        // Heuristic: if starts with known header magic-like structure, strip 8-byte headers.
        $clean = $this->stripTcpHeaders($data);
        // Try 40-byte format first (common: userId(2) + ... ), then 16/8 byte formats
        // Common format (40 bytes): userid(2) uid(2) status(1) timestamp(4) punch(1) ... 
        // Another format (16 bytes) used by some devices
        $len = strlen($clean);
        if ($len % 40 === 0 && $len > 0) {
            $logs = $this->parse40($clean);
        } elseif ($len % 16 === 0 && $len > 0) {
            $logs = $this->parse16($clean);
        } elseif ($len % 8 === 0 && $len > 0) {
            $logs = $this->parse8($clean);
        } else {
            // try to detect: scan for plausible 40-byte records
            $logs = $this->parse40($clean);
            if (empty($logs)) $logs = $this->parse16($clean);
        }
        return $logs;
    }

    private function stripTcpHeaders(string $data): string {
        // ZK TCP packets: 16bit cmd,16bit checksum,16bit session,16bit reply, then payload
        // Data chunks from CMD_DATA (1500/500) may be wrapped. We'll try to detect.
        // If first 2 bytes look like a command (500,1500,2000) and length makes sense, strip 8-byte headers.
        $out = '';
        $offset = 0;
        $len = strlen($data);
        // detect headered chunks
        $looksHeadered = false;
        if ($len >= 8) {
            $cmd = unpack('v', substr($data,0,2))[1];
            if (in_array($cmd, [500,1500,2000,2005], true)) $looksHeadered = true;
        }
        if (!$looksHeadered) return $data;
        while ($offset + 8 <= $len) {
            $cmd = unpack('v', substr($data,$offset,2))[1];
            if (in_array($cmd, [500,1500,2000,2005], true)) {
                // skip 8 byte header
                $offset += 8;
                // For PREPARE_DATA packet, first 4 bytes are total size
                if ($cmd === 1500 && $offset + 4 <= $len) {
                    $offset += 4; // skip size field in prepare
                }
                // consume until next header or end - but we don't know chunk size; 
                // safest: read rest as payload unless we see another header at a plausible boundary
                // Just take the rest from here for simplicity
                $out .= substr($data, $offset);
                break;
            } else {
                // not a header, just append rest
                $out .= substr($data, $offset);
                break;
            }
        }
        return $out !== '' ? $out : $data;
    }

    private function decodeTime(int $t): string {
        // ZK time encoding
        $second = $t % 60; $t = intdiv($t, 60);
        $minute = $t % 60; $t = intdiv($t, 60);
        $hour = $t % 24; $t = intdiv($t, 24);
        $day = $t % 31 + 1; $t = intdiv($t, 31);
        $month = $t % 12 + 1; $t = intdiv($t, 12);
        $year = $t + 2000;
        return sprintf('%04d-%02d-%02d %02d:%02d:%02d', $year, $month, $day, $hour, $minute, $second);
    }

    private function parse40(string $data): array {
        $logs = [];
        $len = strlen($data);
        for ($i = 0; $i + 40 <= $len; $i += 40) {
            $chunk = substr($data, $i, 40);
            $u = unpack('vuserSn/C24userId/Cstatus/Vtimestamp/Cpunch', $chunk);
            $userId = rtrim($this->cleanId(substr($chunk, 2, 24)));
            $status = $u['status'] ?? 0;
            $ts = $u['timestamp'] ?? 0;
            $punch = $u['punch'] ?? 0;
            if ($ts <= 0) continue;
            $time = $this->decodeTime($ts);
            if (strpos($time, '2000-') === 0) continue;
            $logs[] = ['user_id'=>$userId,'timestamp'=>$time,'status'=>$status,'punch'=>$punch];
        }
        return $logs;
    }
    private function parse16(string $data): array {
        $logs = [];
        $len = strlen($data);
        for ($i = 0; $i + 16 <= $len; $i += 16) {
            $chunk = substr($data, $i, 16);
            $u = unpack('VuserId/Vtimestamp/Cstatus/Cpunch/v0', $chunk);
            $ts = $u['timestamp'] ?? 0;
            if ($ts <= 0) continue;
            $time = $this->decodeTime($ts);
            if (strpos($time, '2000-') === 0) continue;
            $logs[] = ['user_id'=>(string)$u['userId'],'timestamp'=>$time,'status'=>$u['status']??0,'punch'=>$u['punch']??0];
        }
        return $logs;
    }
    private function parse8(string $data): array {
        $logs = [];
        $len = strlen($data);
        for ($i = 0; $i + 8 <= $len; $i += 8) {
            $chunk = substr($data, $i, 8);
            $u = unpack('vuserId/Cstatus/Cpunch/Vtimestamp', $chunk);
            $ts = $u['timestamp'] ?? 0;
            if ($ts <= 0) continue;
            $time = $this->decodeTime($ts);
            if (strpos($time, '2000-') === 0) continue;
            $logs[] = ['user_id'=>(string)$u['userId'],'timestamp'=>$time,'status'=>$u['status']??0,'punch'=>$u['punch']??0];
        }
        return $logs;
    }
    private function cleanId(string $s): string {
        $s = rtrim($s, "\0");
        // keep printable
        $out = '';
        for ($i=0;$i<strlen($s);$i++) { $c=ord($s[$i]); if ($c>=32 && $c<=126) $out.=$s[$i]; }
        return $out;
    }
}
