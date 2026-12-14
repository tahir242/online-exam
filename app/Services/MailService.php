<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use RuntimeException;

/**
 * Outgoing e-mail through PHPMailer using the SMTP settings stored in the database.
 * Credentials are never logged. Use SendMailJob to send asynchronously.
 */
class MailService
{
    public function __construct(private SettingsService $settings) {}

    public function isEnabled(): bool
    {
        return (bool) $this->settings->get('mail.enabled') && $this->settings->get('mail.host') !== '';
    }

    /**
     * @throws RuntimeException when the message could not be delivered to the SMTP server
     */
    public function send(string $to, string $subject, string $textBody, ?string $toName = null, ?array $override = null): void
    {
        $cfg = array_merge($this->settings->group('mail'), $override ?? []);
        $appName = (string) $this->settings->get('branding.email_app_name', config('app.name'));

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = (string) $cfg['host'];
            $mail->Port = (int) $cfg['port'];
            $mail->Timeout = (int) ($cfg['timeout'] ?? 15);
            $mail->SMTPAuth = $cfg['username'] !== '';
            $mail->Username = (string) $cfg['username'];
            $mail->Password = (string) $cfg['password'];
            $mail->SMTPSecure = match ($cfg['encryption']) {
                'ssl' => PHPMailer::ENCRYPTION_SMTPS,
                'tls' => PHPMailer::ENCRYPTION_STARTTLS,
                default => '',
            };
            $mail->SMTPAutoTLS = $cfg['encryption'] !== 'none';
            $mail->SMTPDebug = SMTP::DEBUG_OFF;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->setFrom((string) ($cfg['from_email'] ?: $cfg['username']), (string) ($cfg['from_name'] ?: $appName));
            if (! empty($cfg['reply_to'])) {
                $mail->addReplyTo((string) $cfg['reply_to']);
            }
            $mail->addAddress($to, (string) $toName);
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body = view('mail.layout', ['body' => $textBody, 'appName' => $appName, 'subject' => $subject])->render();
            $mail->AltBody = $textBody;
            $mail->send();

            Log::info('Mail sent', ['to' => $this->mask($to), 'subject' => $subject]);
        } catch (MailException $e) {
            Log::error('Mail delivery failed', ['to' => $this->mask($to), 'subject' => $subject, 'error' => $mail->ErrorInfo ?: $e->getMessage()]);
            throw new RuntimeException('E-mail could not be sent: '.($mail->ErrorInfo ?: $e->getMessage()), 0, $e);
        }
    }

    /** Render a template from settings, replacing {placeholders}. */
    public function template(string $name, array $vars): array
    {
        $replace = [];
        foreach ($vars as $k => $v) {
            $replace['{'.$k.'}'] = (string) $v;
        }

        return [
            strtr((string) $this->settings->get("mail.tpl_{$name}_subject"), $replace),
            strtr((string) $this->settings->get("mail.tpl_{$name}_body"), $replace),
        ];
    }

    private function mask(string $email): string
    {
        [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($user, 0, 2).'***@'.$domain;
    }
}
