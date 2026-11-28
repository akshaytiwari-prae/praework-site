<?php
/**
 * Tiny dependency-free SMTP client.
 * Supports implicit TLS (ssl), STARTTLS (tls) and unauthenticated relays.
 */

declare(strict_types=1);

final class SmtpMailer
{
    /** @var resource */
    private $socket;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $secure,
        private readonly string $user,
        private readonly string $pass,
        private readonly int $timeout = 12,
    ) {
    }

    public function send(
        string $fromEmail,
        string $fromName,
        string $to,
        string $subject,
        string $text,
        string $html,
        ?string $replyToEmail = null,
        ?string $replyToName = null,
    ): void {
        $this->connect();
        try {
            $this->expect(220);
            $this->cmd('EHLO ' . $this->hostname(), 250);

            if ($this->secure === 'tls') {
                $this->cmd('STARTTLS', 220);
                $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;
                if (!@stream_socket_enable_crypto($this->socket, true, $method)) {
                    throw new RuntimeException('STARTTLS negotiation failed');
                }
                $this->cmd('EHLO ' . $this->hostname(), 250);
            }

            if ($this->user !== '') {
                $this->cmd('AUTH LOGIN', 334);
                $this->cmd(base64_encode($this->user), 334);
                $this->cmd(base64_encode($this->pass), 235);
            }

            $this->cmd('MAIL FROM:<' . $fromEmail . '>', 250);
            $this->cmd('RCPT TO:<' . $to . '>', [250, 251]);
            $this->cmd('DATA', 354);

            $boundary = 'pw_' . bin2hex(random_bytes(12));
            $headers = [
                'Date: ' . date('r'),
                'From: ' . $this->encodeHeader($fromName) . ' <' . $fromEmail . '>',
                'To: <' . $to . '>',
                'Subject: ' . $this->encodeHeader($subject),
                'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $this->hostname() . '>',
                'MIME-Version: 1.0',
                'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
            ];
            if ($replyToEmail) {
                $headers[] = 'Reply-To: ' . ($replyToName ? $this->encodeHeader($replyToName) . ' ' : '') . '<' . $replyToEmail . '>';
            }

            $body = implode("\r\n", $headers) . "\r\n\r\n"
                . '--' . $boundary . "\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($text), 76, "\r\n")
                . '--' . $boundary . "\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($html), 76, "\r\n")
                . '--' . $boundary . "--\r\n";

            // Dot-stuffing per RFC 5321.
            $body = preg_replace('/^\./m', '..', $body);
            fwrite($this->socket, $body . "\r\n.\r\n");
            $this->expect(250);
            $this->cmd('QUIT', 221);
        } finally {
            @fclose($this->socket);
        }
    }

    private function connect(): void
    {
        $target = ($this->secure === 'ssl' ? 'ssl://' : '') . $this->host . ':' . $this->port;
        $context = stream_context_create([
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true],
        ]);
        $socket = @stream_socket_client($target, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $context);
        if ($socket === false) {
            throw new RuntimeException("Cannot connect to {$this->host}:{$this->port} ({$errno} {$errstr})");
        }
        stream_set_timeout($socket, $this->timeout);
        $this->socket = $socket;
    }

    private function cmd(string $command, int|array $expected): void
    {
        fwrite($this->socket, $command . "\r\n");
        $this->expect($expected);
    }

    private function expect(int|array $expected): void
    {
        $code = (int) substr($this->readResponse(), 0, 3);
        $allowed = (array) $expected;
        if (!in_array($code, $allowed, true)) {
            throw new RuntimeException("SMTP expected " . implode('/', $allowed) . ", got {$code}");
        }
    }

    private function readResponse(): string
    {
        $response = '';
        while (($line = fgets($this->socket, 1024)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        if ($response === '') {
            throw new RuntimeException('SMTP connection closed unexpectedly');
        }
        return $response;
    }

    private function hostname(): string
    {
        $host = parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? 'praeworks.test'), PHP_URL_HOST);
        return $host ?: 'praeworks.test';
    }

    private function encodeHeader(string $value): string
    {
        return '=?UTF-8?B?' . base64_encode($value) . '?=';
    }
}
