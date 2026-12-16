<?php
// E-post via SMTP (uppgifterna fylls i under Admin → Inställningar).
// Om SMTP inte är inställt sparas mejlet bara i utskicksloggen (Admin → Utskick),
// så att inget försvinner tyst.

declare(strict_types=1);

// $attachments: [[filnamn, mime-typ, innehåll], …]
// $smtp: andra SMTP-uppgifter än de sparade (används av testmejlet innan man sparat).
function send_mail(string $to, string $subject, string $text, array $attachments = [], ?array $smtp = null): array
{
    $s = DB::$d['settings'];
    $smtp ??= $s['smtp'];
    $entry = ['id' => id(), 'to' => $to, 'subject' => $subject, 'text' => $text, 'at' => now_iso(), 'status' => 'ej skickat (SMTP saknas)'] + ($attachments ? ['attachments' => array_map(fn($a) => $a[0], $attachments)] : []);
    if (DEMO) $entry['status'] = 'testversion – skickas inte';
    elseif (!empty($smtp['host']) && !empty($smtp['from'])) {
        try {
            smtp_send($smtp, (string) $s['siteName'], $to, $subject, $text, $attachments);
            $entry['status'] = 'skickat';
        } catch (Throwable $e) {
            $entry['status'] = 'fel: ' . $e->getMessage();
        }
    }
    DB::upgrade();
    array_unshift(DB::$d['mailLog'], $entry);
    DB::$d['mailLog'] = array_slice(DB::$d['mailLog'], 0, 300);
    DB::save();
    return $entry;
}

function smtp_send(array $cfg, string $fromName, string $to, string $subject, string $text, array $attachments = []): void
{
    $clean = fn($s) => str_replace(["\r", "\n"], '', (string) $s);
    $to = $clean($to); $from = $clean($cfg['from']);
    if (!is_email($to)) throw new RuntimeException('ogiltig mottagare');
    $host = $clean($cfg['host']);
    $port = (int) ($cfg['port'] ?: 587);
    $ssl = !empty($cfg['secure']) || $port === 465;

    $ctx = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host]]);
    $fp = @stream_socket_client(($ssl ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) throw new RuntimeException("kunde inte ansluta till $host:$port ($errstr)");
    stream_set_timeout($fp, 30);

    $read = function () use ($fp): string {
        $out = '';
        while (($line = fgets($fp, 1024)) !== false) {
            $out .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $out;
    };
    $cmd = function (?string $c, array $ok) use ($fp, $read): string {
        if ($c !== null) fwrite($fp, $c . "\r\n");
        $r = $read();
        if (!in_array((int) substr($r, 0, 3), $ok, true)) throw new RuntimeException(trim($r) !== '' ? trim(preg_replace('/\s+/', ' ', $r)) : 'inget svar från e-postservern');
        return $r;
    };

    try {
        $cmd(null, [220]);
        $helo = preg_replace('/[^\w.-]/', '', explode('@', $from)[1] ?? 'localhost') ?: 'localhost';
        $ehlo = $cmd("EHLO $helo", [250]);
        if (!$ssl && stripos($ehlo, 'STARTTLS') !== false) {
            $cmd('STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException('kunde inte starta kryptering (STARTTLS)');
            $ehlo = $cmd("EHLO $helo", [250]);
        }
        if (!empty($cfg['user'])) {
            // Logga in med de sätt servern erbjuder (PLAIN och/eller LOGIN); misslyckas det ena provas det andra.
            $user = (string) $cfg['user']; $pass = (string) $cfg['pass'];
            $mechs = preg_match('/^250[ -]AUTH[ =](.*)$/mi', $ehlo, $m) ? preg_split('/\s+/', strtoupper(trim($m[1]))) : [];
            $tries = array_values(array_filter(['PLAIN', 'LOGIN'], fn($x) => !$mechs || in_array($x, $mechs, true))) ?: ['LOGIN', 'PLAIN'];
            $err = null;
            foreach ($tries as $mech) {
                try {
                    if ($mech === 'PLAIN') $cmd('AUTH PLAIN ' . base64_encode("\0$user\0$pass"), [235]);
                    else { $cmd('AUTH LOGIN', [334]); $cmd(base64_encode($user), [334]); $cmd(base64_encode($pass), [235]); }
                    $err = null;
                    break;
                } catch (RuntimeException $e) { $err = $e; }
            }
            if ($err) throw new RuntimeException($err->getMessage() . ' – servern godkände inte inloggningen (användarnamn ' . $user . ', lösenordet som användes har ' . mb_strlen($pass) . ' tecken)');
        }
        $cmd("MAIL FROM:<$from>", [250]);
        $cmd("RCPT TO:<$to>", [250, 251]);
        $cmd('DATA', [354]);
        $body = preg_replace("/\r\n|\r|\n/", "\r\n", $text);
        $headers = [
            'Date: ' . date('r'),
            'From: ' . mb_encode_mimeheader($fromName, 'UTF-8', 'B', "\r\n", 6) . " <$from>",
            "To: <$to>",
            'Subject: ' . mb_encode_mimeheader($clean($subject), 'UTF-8', 'B', "\r\n", 9),
            'Message-ID: <' . id() . id() . '@' . $helo . '>',
            'MIME-Version: 1.0',
        ];
        $b64 = fn($x) => rtrim(chunk_split(base64_encode($x), 76, "\r\n"));
        if (!$attachments) {
            $headers[] = 'Content-Type: text/plain; charset=UTF-8';
            $headers[] = 'Content-Transfer-Encoding: base64';
            $data = $b64($body);
        } else {
            $bnd = 'b' . bin2hex(random_bytes(12));
            $headers[] = "Content-Type: multipart/mixed; boundary=\"$bnd\"";
            $data = "--$bnd\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($body) . "\r\n";
            foreach ($attachments as [$name, $mime, $bytes]) {
                $name = preg_replace('/[^\w.-]/', '_', (string) $name);
                $data .= "--$bnd\r\nContent-Type: $mime; name=\"$name\"\r\nContent-Disposition: attachment; filename=\"$name\"\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($bytes) . "\r\n";
            }
            $data .= "--$bnd--";
        }
        fwrite($fp, implode("\r\n", $headers) . "\r\n\r\n" . $data . "\r\n");
        $cmd('.', [250]);
        try { $cmd('QUIT', [221]); } catch (Throwable) {}
    } finally {
        fclose($fp);
    }
}
