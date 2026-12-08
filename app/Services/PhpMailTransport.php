<?php

declare(strict_types=1);

namespace Vroum\Services;

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

final class PhpMailTransport implements MailTransport
{
    public function send(string $recipient, string $subject, string $body): bool
    {
        $sender = getenv('VROUM_MAIL_FROM');
        $senderName = getenv('VROUM_MAIL_FROM_NAME');
        $host = getenv('VROUM_SMTP_HOST');
        $port = filter_var(getenv('VROUM_SMTP_PORT'), FILTER_VALIDATE_INT);
        $username = getenv('VROUM_SMTP_USERNAME');
        $password = getenv('VROUM_SMTP_PASSWORD');
        $encryption = strtolower((string) (getenv('VROUM_SMTP_ENCRYPTION') ?: 'tls'));
        if (
            !is_string($sender)
            || filter_var($sender, FILTER_VALIDATE_EMAIL) === false
            || filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
            || preg_match('/[\r\n]/', $subject) === 1
            || !is_string($host)
            || $host === ''
            || preg_match('/[\r\n\/]/', $host) === 1
            || (
                filter_var($host, FILTER_VALIDATE_IP) === false
                && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false
            )
            || $port === false
            || $port < 1
            || $port > 65535
            || !is_string($username)
            || !is_string($password)
            || (($username === '') !== ($password === ''))
            || preg_match('/[\r\n]/', $username . $password) === 1
            || (is_string($senderName) && preg_match('/[\r\n]/', $senderName) === 1)
            || !in_array($encryption, ['tls', 'ssl'], true)
        ) {
            return false;
        }

        try {
            $mailer = new PHPMailer(true);
            $mailer->isSMTP();
            $mailer->Host = $host;
            $mailer->Port = $port;
            $mailer->SMTPAuth = $username !== '';
            $mailer->Username = $username;
            $mailer->Password = $password;
            $mailer->SMTPSecure = $encryption === 'ssl'
                ? PHPMailer::ENCRYPTION_SMTPS
                : PHPMailer::ENCRYPTION_STARTTLS;
            $mailer->Timeout = 10;
            $mailer->CharSet = PHPMailer::CHARSET_UTF8;
            $mailer->setFrom($sender, is_string($senderName) && $senderName !== '' ? $senderName : 'Vroum');
            $mailer->addAddress($recipient);
            $mailer->Subject = $subject;
            $mailer->Body = $body;
            $mailer->isHTML(false);

            return $mailer->send();
        } catch (MailException) {
            error_log('Vroum SMTP delivery failed. Check SMTP configuration and server logs.');
            return false;
        }
    }
}
