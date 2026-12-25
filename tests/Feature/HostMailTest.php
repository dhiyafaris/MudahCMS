<?php

namespace Tests\Feature;

use Tests\TestCase;

/** cPanel Auto Mail on hosts that turn off some of PHP's functions. */
class HostMailTest extends TestCase
{
    private const SETTINGS = [
        'site_title' => 'Kedai Ujian & Ñandú',
        'notify_email_mode' => 'cpanel',
        'notify_email_to' => 'owner@example.com, staff@example.com',
        'notify_email_from' => 'shop@example.com',
        'notify_email_from_name' => "Kedai\r\nBcc: other@example.com",
    ];

    public function test_it_sends_with_php_mail_when_proc_open_is_off(): void
    {
        [$result, $mail] = $this->send('proc_open');

        $this->assertTrue($result['ok'], $result['message']);
        [$options, $message] = explode("\n", $mail, 2);
        $this->assertStringContainsString('-fshop@example.com', $options);
        [$headers, $body] = explode("\n\n", str_replace("\r\n", "\n", $message), 2);
        $this->assertMatchesRegularExpression('/^To: owner@example\.com,\s+staff@example\.com$/m', $headers);
        $this->assertSame(1, preg_match_all('/^To:/m', $headers));
        $this->assertSame(1, preg_match_all('/^Subject:/m', $headers));
        $this->assertStringContainsString('[Kedai Ujian & Ñandú]', iconv_mime_decode_headers($headers, 0, 'UTF-8')['Subject']);
        $this->assertStringContainsString('shop@example.com', $headers);
        $this->assertDoesNotMatchRegularExpression('/^Bcc:/mi', $headers);
        $this->assertStringContainsString('Content-Transfer-Encoding: quoted-printable', $headers);
        $this->assertStringContainsString('Ñandú', quoted_printable_decode($body));
    }

    public function test_a_strange_sender_address_never_reaches_the_command_line(): void
    {
        [$result, $mail] = $this->send('proc_open', ['notify_email_from' => "a'-X/tmp/x'b@example.com"]);

        $this->assertTrue($result['ok'], $result['message']);
        $this->assertStringNotContainsString('-f', explode("\n", $mail, 2)[0]);
        $this->assertStringNotContainsString('-X', explode("\n", $mail, 2)[0]);
    }

    public function test_the_message_says_what_to_do_when_the_host_sends_no_mail_at_all(): void
    {
        // PHP on Windows doesn't notice when the mail program fails.
        foreach (['proc_open,mail' => 0] + (PHP_OS_FAMILY === 'Windows' ? [] : ['proc_open' => 1]) as $off => $exit) {
            [$result] = $this->send($off, [], $exit);
            $this->assertFalse($result['ok']);
            $this->assertStringContainsString('Choose Custom SMTP', $result['message']);
        }
    }

    /**
     * @param  array<string, string>  $settings
     * @return array{array{ok: bool, message: string}, string}
     */
    private function send(string $functionsOff, array $settings = [], int $mailExit = 0): array
    {
        $database = (string) tempnam(sys_get_temp_dir(), 'mail');
        $file = (string) tempnam(sys_get_temp_dir(), 'mail');
        try {
            $process = proc_open([
                PHP_BINARY, '-d', 'disable_functions='.$functionsOff,
                '-d', "sendmail_path='\"".PHP_BINARY."\" tests/scripts/fake-sendmail.php'",
                base_path('tests/scripts/send-test-email.php'),
            ], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, base_path(), [
                ...getenv(), 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => $database, 'CACHE_STORE' => 'array',
                'TEST_SETTINGS' => (string) json_encode($settings + self::SETTINGS),
                'TEST_MAIL_FILE' => $file, 'TEST_MAIL_EXIT' => (string) $mailExit,
            ]);
            $output = (string) stream_get_contents($pipes[1]);
            $errors = (string) stream_get_contents($pipes[2]);
            proc_close($process);
            $result = json_decode($output, true);
            $this->assertIsArray($result, $output.$errors);

            return [$result, (string) file_get_contents($file)];
        } finally {
            array_map('unlink', [$database, $file]);
        }
    }
}
