<?php

namespace App\Hemu;

use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

// src/lib/mail.js — email (SMTP, masalan Gmail). Sozlamalar admin paneldan (settings)
class Mail
{
    public static function enabled(): bool
    {
        return Cfg::get('mailProvider') === 'smtp' && (bool) (Cfg::get('smtp.host') && Cfg::get('smtp.user') && Cfg::get('smtp.pass'));
    }

    public static function maskEmail(?string $e): string
    {
        return preg_replace('/^(.{1,2})[^@]*(@.*)$/u', '$1***$2', (string) $e);
    }

    private static function log(?string $to, string $provider, bool $ok, ?string $error = null): void
    {
        try {
            Db::insert('sms_log', ['phone' => self::maskEmail($to), 'provider' => "email:$provider", 'ok' => $ok ? 1 : 0, 'error' => $error ? mb_substr($error, 0, 300) : null]);
        } catch (\Throwable $e) {}
    }

    // $msg: to, subject, text, html
    public static function send(array $msg): array
    {
        $test = Cfg::get('isTest');
        $provider = $test ? 'log' : Cfg::get('mailProvider');
        if ($provider !== 'smtp') {
            if (!$test) logger()->info("[email] {$msg['to']}: {$msg['subject']}");
            self::log($msg['to'], 'log', $provider === 'log' || $test, $provider === 'off' ? "Email o'chiq" : null);
            if ($provider === 'off' && !$test) throw new \RuntimeException("Email yuborish o'chirilgan (admin → Integratsiyalar → Email)");
            return ['ok' => true, 'provider' => 'log'];
        }
        try {
            $s = Cfg::get('smtp');
            $scheme = ((int) $s['port']) === 465 ? 'smtps' : 'smtp';
            $dsn = sprintf('%s://%s:%s@%s:%d', $scheme, rawurlencode($s['user']), rawurlencode($s['pass']), $s['host'], $s['port']);
            $mailer = new Mailer(Transport::fromDsn($dsn));
            $email = (new Email())->from(new Address($s['user'], $s['from'] ?: 'HEMU.UZ'))->to($msg['to'])->subject($msg['subject'])->text($msg['text']);
            if (!empty($msg['html'])) $email->html($msg['html']);
            $mailer->send($email);
            self::log($msg['to'], 'smtp', true);
            return ['ok' => true, 'provider' => 'smtp'];
        } catch (\Throwable $e) {
            self::log($msg['to'], 'smtp', false, $e->getMessage());
            throw $e;
        }
    }

    public static function codeEmail(string $lang, string $code): array
    {
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        $rtl = in_array($lang, ['prs', 'ps'], true);
        $subject = I18n::t($lang, 'mail.otp_subject', ['code' => $code]);
        $intro = I18n::t($lang, 'mail.otp_intro');
        $ttl = I18n::t($lang, 'mail.otp_ttl', ['min' => (int) round(Cfg::get('otpTtlSec') / 60)]);
        $ignore = I18n::t($lang, 'mail.otp_ignore');
        $text = "$intro\n\n$code\n\n$ttl\n$ignore\n\n— HEMU.UZ";
        $dir = $rtl ? 'rtl' : 'ltr';
        $html = "<!doctype html><html dir=\"$dir\"><body style=\"margin:0;background:#f3f5f9;font-family:Arial,Helvetica,sans-serif;color:#0f1f3d\">"
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f5f9;padding:24px 12px"><tr><td align="center">'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:14px;overflow:hidden">'
            . '<tr><td style="background:#0f2a5c;padding:18px 24px;color:#ffffff;font-size:20px;font-weight:bold;letter-spacing:.5px">HEMU<span style="color:#ffc93c">.UZ</span></td></tr>'
            . '<tr><td style="padding:28px 24px 8px;font-size:16px;line-height:1.5">' . $e($intro) . '</td></tr>'
            . '<tr><td align="center" style="padding:12px 24px"><div style="display:inline-block;background:#eef3ff;border:1px solid #d6e2ff;border-radius:12px;padding:14px 26px;font-size:34px;font-weight:bold;letter-spacing:8px;color:#0f2a5c;font-family:\'Courier New\',monospace">' . $e($code) . '</div></td></tr>'
            . '<tr><td style="padding:12px 24px 4px;font-size:14px;color:#55607a">' . $e($ttl) . '</td></tr>'
            . '<tr><td style="padding:4px 24px 28px;font-size:13px;color:#8a93a8">' . $e($ignore) . '</td></tr>'
            . '</table></td></tr></table></body></html>';
        return ['subject' => $subject, 'text' => $text, 'html' => $html];
    }
}
