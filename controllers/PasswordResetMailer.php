<?php

declare(strict_types=1);

namespace Sanad\Controllers;

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;
use Sanad\Models\PasswordResetMessages;

require_once dirname(__DIR__) . '/PHPMailer/src/Exception.php';
require_once dirname(__DIR__) . '/PHPMailer/src/PHPMailer.php';
require_once dirname(__DIR__) . '/PHPMailer/src/SMTP.php';

/** Sends the password-reset e-mail through Gmail SMTP (smtp.gmail.com:587, STARTTLS). */
class PasswordResetMailer
{
    /** @param array<string, mixed> $smtp the 'smtp' section of config/mail.php */
    public function __construct(private readonly array $smtp)
    {
    }

    public function isConfigured(): bool
    {
        $user = (string) ($this->smtp['username'] ?? '');
        $pass = $this->password();

        return $user !== ''
            && !str_starts_with($user, 'YOUR_')
            && $pass !== ''
            && !str_starts_with($pass, 'YOUR_');
    }

    /** @throws MailException when the message could not be sent */
    public function sendResetLink(string $toEmail, string $toName, string $link, string $lang): void
    {
        $lang = $lang === 'ar' ? 'ar' : 'en';
        $safeLink = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');
        $safeName = htmlspecialchars($toName !== '' ? $toName : $toEmail, ENT_QUOTES, 'UTF-8');

        if ($lang === 'ar') {
            $html = '<div dir="rtl" style="font-family:Tahoma,Arial,sans-serif;line-height:1.7">'
                . "<p>مرحبًا {$safeName}،</p>"
                . '<p>تلقينا طلبًا لإعادة تعيين كلمة المرور لحسابك في مستشفى سند. اضغط على الزر أدناه لاختيار كلمة مرور جديدة. الرابط صالح لمدة ساعة واحدة.</p>'
                . "<p><a href=\"{$safeLink}\" style=\"display:inline-block;padding:12px 22px;background:#1f7a5a;color:#fff;text-decoration:none;border-radius:8px\">إعادة تعيين كلمة المرور</a></p>"
                . "<p>إذا لم يعمل الزر، انسخ هذا الرابط في المتصفح:<br><span dir=\"ltr\">{$safeLink}</span></p>"
                . '<p>إذا لم تطلب ذلك، يمكنك تجاهل هذه الرسالة وستبقى كلمة المرور كما هي.</p></div>';
            $plain = "مرحبًا {$toName}،\n\nافتح الرابط التالي لإعادة تعيين كلمة المرور (صالح لمدة ساعة واحدة):\n{$link}\n\nإذا لم تطلب ذلك، تجاهل هذه الرسالة.";
        } else {
            $html = '<div style="font-family:Arial,sans-serif;line-height:1.7">'
                . "<p>Hello {$safeName},</p>"
                . '<p>We received a request to reset the password of your Sanad Hospital account. Click the button below to choose a new password. The link is valid for 1 hour.</p>'
                . "<p><a href=\"{$safeLink}\" style=\"display:inline-block;padding:12px 22px;background:#1f7a5a;color:#fff;text-decoration:none;border-radius:8px\">Reset password</a></p>"
                . "<p>If the button does not work, copy this link into your browser:<br>{$safeLink}</p>"
                . '<p>If you did not request this, you can safely ignore this email &mdash; your password will not change.</p></div>';
            $plain = "Hello {$toName},\n\nOpen this link to reset your password (valid for 1 hour):\n{$link}\n\nIf you did not request this, ignore this email.";
        }

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = (string) $this->smtp['host'];
        $mail->Port = (int) $this->smtp['port'];
        $mail->SMTPAuth = true;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Username = (string) $this->smtp['username'];
        $mail->Password = $this->password();
        $mail->SMTPDebug = (int) ($this->smtp['debug'] ?? 0);
        $mail->Debugoutput = 'error_log'; // never print debug text into the JSON response
        $mail->CharSet = PHPMailer::CHARSET_UTF8;

        $mail->setFrom((string) $this->smtp['username'], (string) ($this->smtp['from_name'] ?? 'Sanad Hospital'));
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = PasswordResetMessages::get('mail_subject', $lang);
        $mail->Body = $html;
        $mail->AltBody = $plain;

        $mail->send();
    }

    /** Google shows App Passwords as "abcd efgh ijkl mnop"; the spaces are not part of it. */
    private function password(): string
    {
        return str_replace(' ', '', (string) ($this->smtp['password'] ?? ''));
    }
}
