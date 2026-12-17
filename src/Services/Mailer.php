<?php
declare(strict_types=1);

namespace NSXCA\Services;

/**
 * Plain-text email through PHP's mail() (Bluehost's local mail server).
 * config 'mail':
 *   transport  'mail' (send) or 'log' (write to the PHP error log instead; for local testing)
 *   from       sender address; should be a real mailbox on the site's own domain
 *              so messages aren't marked as spam. Default no-reply@<base_url host>.
 *   from_name  sender display name
 * The visitor's address goes in Reply-To, so the rep can just hit Reply.
 */
final class Mailer
{
    public function __construct(private array $config)
    {
    }

    public function send(string $to, string $subject, string $body, ?string $replyTo = null, ?string $replyName = null): bool
    {
        $clean = fn (?string $s) => trim(str_replace(["\r", "\n", '"'], ' ', (string) $s));   // no header injection
        $to = $clean($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $from = $clean($this->config['from'] ?? '');
        if (!filter_var($from, FILTER_VALIDATE_EMAIL)) {
            $host = (string) parse_url((string) config('base_url'), PHP_URL_HOST) ?: 'localhost';
            $from = 'no-reply@' . preg_replace('/^www\./', '', $host);
        }
        $fromName = $clean($this->config['from_name'] ?? config('site_name', 'NSXCA'));
        $headers = [
            'From' => "\"{$fromName}\" <{$from}>",
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Content-Transfer-Encoding' => '8bit',
            'X-Mailer' => 'NSXCA site',
        ];
        $replyTo = $clean($replyTo);
        if (filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
            $headers['Reply-To'] = $replyName ? '"' . $clean($replyName) . "\" <{$replyTo}>" : $replyTo;
        }
        $subject = '=?UTF-8?B?' . base64_encode($clean($subject)) . '?=';

        if (($this->config['transport'] ?? 'mail') === 'log') {
            error_log("[mail] (log transport) to {$to}: {$clean($subject)}\n" . $body);
            return true;
        }
        $ok = @mail($to, $subject, str_replace("\r\n", "\n", $body), $headers, '-f' . $from);
        if (!$ok) {
            error_log("[mail] mail() failed sending to {$to}");
        }
        return $ok;
    }
}
