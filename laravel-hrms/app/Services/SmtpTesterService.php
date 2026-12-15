<?php

namespace App\Services;

use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

class SmtpTesterService
{
    /**
     * Build a deterministic signature for a set of SMTP credentials so save endpoints
     * only accept credentials that passed a live test email delivery.
     *
     * @param  array<string, mixed>  $config
     */
    public function signature(array $config): string
    {
        $normalized = [
            'host' => trim((string) ($config['mail_host'] ?? '')),
            'port' => (int) ($config['mail_port'] ?? 587),
            'username' => trim((string) ($config['mail_username'] ?? '')),
            'password' => (string) ($config['mail_password'] ?? ''),
            'encryption' => strtolower(trim((string) ($config['mail_encryption'] ?? 'tls'))),
            'from_address' => strtolower(trim((string) ($config['mail_from_address'] ?? ''))),
            'from_name' => trim((string) ($config['mail_from_name'] ?? '')),
        ];

        return hash('sha256', (string) json_encode($normalized));
    }

    /**
     * Send a real test email using the exact submitted SMTP credentials.
     *
     * @param  array<string, mixed>  $config
     */
    public function sendTestEmail(array $config, string $recipientEmail, string $companyName = 'Company HRMS'): void
    {
        $host = trim((string) $config['mail_host']);
        $port = (int) $config['mail_port'];
        $encryption = strtolower(trim((string) ($config['mail_encryption'] ?? 'tls')));
        $useImplicitTls = $encryption === 'ssl';

        $transport = new EsmtpTransport($host, $port, $useImplicitTls);
        $transport->setUsername((string) $config['mail_username']);
        $transport->setPassword((string) $config['mail_password']);

        if ($encryption === 'none') {
            $transport->setAutoTls(false);
        }

        $mailer = new Mailer($transport);
        $fromAddress = trim((string) $config['mail_from_address']);
        $fromName = trim((string) ($config['mail_from_name'] ?? $companyName));

        $email = (new Email())
            ->from($fromName !== '' ? new Address($fromAddress, $fromName) : $fromAddress)
            ->to(trim($recipientEmail))
            ->subject("SMTP Test Email — {$companyName}")
            ->text(
                "Hello,\n\n"
                . "This is a test email from {$companyName} confirming that your SMTP credentials are working properly.\n\n"
                . "SMTP Host: {$host}\n"
                . "SMTP Port: {$port}\n"
                . "Encryption: " . strtoupper($encryption) . "\n"
                . "Sent At: " . now()->toDateTimeString() . "\n"
            );

        $mailer->send($email);
    }
}
