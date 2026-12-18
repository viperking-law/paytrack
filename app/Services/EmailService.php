<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\Helpers\Config;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as MailException;

final class EmailService
{
    /** @var callable|null Optional transport override for automated tests */
    private $testTransport;

    public function __construct(
        private readonly Logger $logger,
        ?callable $testTransport = null
    ) {
        $this->testTransport = $testTransport;
    }

    public function sendVerificationEmail(string $toEmail, string $toName, string $plainToken): void
    {
        $appUrl = (string) Config::get('app.url', 'http://localhost');
        $verifyUrl = $appUrl . '/verify-email/confirm?token=' . urlencode($plainToken);

        $subject = 'Verify your PayTrack email address';
        $body = "Hello {$toName},\n\n"
            . "Please verify your email address by visiting the link below (valid for 24 hours):\n"
            . "{$verifyUrl}\n\n"
            . "If you did not create a PayTrack account, you can ignore this email.\n";

        $this->send($toEmail, $toName, $subject, $body, [
            'type' => 'email_verification',
            'token' => $plainToken,
            'url' => $verifyUrl,
        ]);
    }

    public function sendPasswordResetEmail(string $toEmail, string $toName, string $plainToken): void
    {
        $appUrl = (string) Config::get('app.url', 'http://localhost');
        $resetUrl = $appUrl . '/reset-password?token=' . urlencode($plainToken);

        $subject = 'Reset your PayTrack password';
        $body = "Hello {$toName},\n\n"
            . "A password reset was requested for your PayTrack account. Use the link below (valid for 60 minutes):\n"
            . "{$resetUrl}\n\n"
            . "If you did not request this, you can safely ignore this email.\n";

        $this->send($toEmail, $toName, $subject, $body, [
            'type' => 'password_reset',
            'token' => $plainToken,
            'url' => $resetUrl,
        ]);
    }

    public function sendInvoiceEmail(
        string $toEmail,
        string $toName,
        string $invoiceNumber,
        string $pdfBytes,
        string $totalFormatted
    ): void {
        $subject = "Invoice {$invoiceNumber} from PayTrack";
        $body = "Hello {$toName},\n\n"
            . "Please find attached invoice {$invoiceNumber} for {$totalFormatted}.\n\n"
            . "Thank you for your business.\n";

        $this->send($toEmail, $toName, $subject, $body, [
            'type' => 'invoice_email',
            'invoice_number' => $invoiceNumber,
        ], [
            'content' => $pdfBytes,
            'filename' => $invoiceNumber . '.pdf',
            'mime' => 'application/pdf',
        ]);
    }

    /**
     * @param array<string, mixed> $meta
     */
    public function sendReminderEmail(string $toEmail, string $toName, string $subject, string $body, array $meta = []): void
    {
        $this->send($toEmail, $toName, $subject, $body, array_merge(['type' => 'payment_reminder'], $meta));
    }

    /**
     * @param array<string, mixed> $meta
     * @param array{content: string, filename: string, mime: string}|null $attachment
     */
    private function send(string $toEmail, string $toName, string $subject, string $body, array $meta = [], ?array $attachment = null): void
    {
        if ($this->testTransport !== null) {
            ($this->testTransport)($toEmail, $toName, $subject, $body, $meta);
            return;
        }

        $host = (string) Config::get('mail.host', '');
        if ($host === '') {
            $this->logger->warning('Mail host not configured; email not dispatched', [
                'to' => $toEmail,
                'subject' => $subject,
            ]);
            return;
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = $host;
            $mail->Port = (int) Config::get('mail.port', 1025);

            $username = (string) Config::get('mail.username', '');
            $password = (string) Config::get('mail.password', '');
            if ($username !== '') {
                $mail->SMTPAuth = true;
                $mail->Username = $username;
                $mail->Password = $password;
            }

            $encryption = (string) Config::get('mail.encryption', '');
            if ($encryption === 'tls' || $encryption === 'ssl') {
                $mail->SMTPSecure = $encryption;
            }

            $mail->setFrom(
                (string) Config::get('mail.from_address', 'noreply@paytrack.local'),
                (string) Config::get('mail.from_name', 'PayTrack')
            );
            $mail->addAddress($toEmail, $toName);
            $mail->Subject = $subject;
            $mail->Body = $body;
            $mail->CharSet = 'UTF-8';

            if ($attachment !== null) {
                $mail->addStringAttachment($attachment['content'], $attachment['filename'], PHPMailer::ENCODING_BASE64, $attachment['mime']);
            }

            $mail->send();
            $this->logger->info('Email dispatched', [
                'to' => $toEmail,
                'subject' => $subject,
                'type' => $meta['type'] ?? 'generic',
            ]);
        } catch (MailException $e) {
            // Never log SMTP credentials or tokens
            $this->logger->error('Email dispatch failed', [
                'to' => $toEmail,
                'subject' => $subject,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
