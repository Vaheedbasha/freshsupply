<?php
/**
 * FreshSupply — SMTP Mailer Helper
 * 
 * Uses PHPMailer with SMTP for reliable email delivery.
 * Supports both plain-text and professional HTML email templates.
 * Configure SMTP_USER, SMTP_PASS, and SMTP_FROM in includes/config.php
 */

require_once __DIR__ . '/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

/**
 * Build a professional HTML email.
 *
 * @param string $type      'verify' | 'resend' | 'reset'
 * @param string $name      Recipient name
 * @param string $actionUrl The verification or reset URL
 * @return string Complete HTML email body
 */
function buildEmailHtml(string $type, string $name, string $actionUrl): string
{
    $appName = APP_NAME;
    $phone   = defined('SUPPLIER_PHONE') ? SUPPLIER_PHONE : '';
    $whatsapp = defined('SUPPLIER_WHATSAPP') ? SUPPLIER_WHATSAPP : $phone;
    $telHref  = function_exists("fs_phone_e164") ? "+" . fs_phone_e164((string)$phone) : (string)$phone;

    // ── Content per type ─────────────────────────────────────────
    switch ($type) {
        case 'verify':
        case 'resend':
            $heading  = 'Verify Your Email Address';
            $intro    = "Thank you for signing up with {$appName}!";
            $detail   = 'Please click the button below to verify your email address and activate your account.';
            $expiry   = 'This link expires in 24 hours.';
            $btnText  = 'Verify Email';
            $altLine  = 'If the button does not work, copy and paste this link into your browser:';
            break;

        case 'reset':
            $heading  = 'Reset Your Password';
            $intro    = 'We received a request to reset your password.';
            $detail   = 'Click the button below to set a new password for your account.';
            $expiry   = 'This link expires in 1 hour.';
            $btnText  = 'Reset Password';
            $altLine  = 'If the button does not work, copy and paste this link into your browser:';
            break;

        case 'admin_reset':
            $heading  = 'Reset Your Admin Password';
            $intro    = 'We received a request to reset the password of your admin sign-in.';
            $detail   = 'Click the button below to set a new password.';
            $expiry   = 'This link works once and expires in 30 minutes.';
            $btnText  = 'Reset Password';
            $altLine  = 'If the button does not work, copy and paste this link into your browser:';
            break;

        default:
            $heading  = '';
            $intro    = '';
            $detail   = '';
            $expiry   = '';
            $btnText  = 'Open Link';
            $altLine  = '';
    }

    $ignoreLine = ($type === 'reset' || $type === 'admin_reset')
        ? 'If you did not request a password reset, please ignore this email.'
        : 'If you did not sign up, please ignore this email.';
    $hostDomain = $_SERVER['HTTP_HOST'] ?? '';

    // ── Clean Compact HTML Template ──────────────────────────────
    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="color-scheme" content="light">
<meta name="supported-color-schemes" content="light">
<title>{$heading} - {$appName}</title>
<!--[if mso]>
<style type="text/css">
  table { border-collapse: collapse; }
  .fallback-font { font-family: Georgia, 'Times New Roman', serif !important; }
</style>
<![endif]-->
<style>
  body, table, td { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
  img { border: 0; line-height: 100%; outline: none; text-decoration: none; }
  a { text-decoration: none; }

  @media screen and (max-width: 480px) {
    .container { width: 100% !important; }
    .pad { padding-left: 20px !important; padding-right: 20px !important; }
    .headline { font-size: 20px !important; }
    .btn-cell a { display: block !important; padding: 13px 0 !important; }
    .stack { display: block !important; width: 100% !important; text-align: center !important; }
    .stack-spacer { display: none !important; }
  }
</style>
</head>
<body style="margin:0; padding:0; background:#F4EFE6;">
<!-- preheader (hidden) -->
<div style="display:none; max-height:0; overflow:hidden; opacity:0; font-size:1px; line-height:1px; color:#F4EFE6;">
  {$intro}
</div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4EFE6;">
  <tr>
    <td align="center" style="padding:32px 16px;">

      <table role="presentation" class="container" width="480" cellpadding="0" cellspacing="0" style="width:480px; max-width:480px;">

        <!-- wordmark, sits above the card, on the paper background -->
        <tr>
          <td align="center" style="padding:0 0 18px;">
            <span style="font-family:Georgia,'Times New Roman',serif; font-size:15px; letter-spacing:0.3px; color:#1F3A2A;">fresh</span><span style="font-family:Georgia,'Times New Roman',serif; font-size:15px; font-weight:700; letter-spacing:0.3px; color:#1F3A2A;">supply</span>
          </td>
        </tr>

        <!-- card -->
        <tr>
          <td class="pad" style="background:#FFFFFF; border:1px solid #E3DBC9; border-radius:3px; padding:36px 34px 30px;">

            <!-- seed-row divider mark: a small solid dot flanked by hairlines -->
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 22px;">
              <tr>
                <td style="border-top:1px solid #E3DBC9; font-size:0; line-height:0;">&nbsp;</td>
                <td width="8" style="padding:0 8px;"><span style="display:inline-block; width:5px; height:5px; border-radius:50%; background:#1F3A2A;">&nbsp;</span></td>
                <td style="border-top:1px solid #E3DBC9; font-size:0; line-height:0; width:100%;">&nbsp;</td>
              </tr>
            </table>

            <p class="headline" style="margin:0 0 4px; font-family:Georgia,'Times New Roman',serif; font-size:22px; font-weight:700; color:#1F3A2A;">
              Hi {$name},
            </p>

            <p style="margin:14px 0 0; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif; font-size:14.5px; line-height:1.6; color:#4A4740;">
              {$intro}
            </p>
            <p style="margin:10px 0 26px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif; font-size:14.5px; line-height:1.6; color:#4A4740;">
              {$detail}
            </p>

            <!-- CTA -->
            <table role="presentation" cellpadding="0" cellspacing="0" width="100%">
              <tr>
                <td align="center" class="btn-cell" style="padding:0 0 14px;">
                  <a href="{$actionUrl}" style="display:inline-block; min-width:180px; background:#1F3A2A; color:#FFFFFF; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif; font-size:14px; font-weight:600; letter-spacing:0.2px; padding:13px 30px; border-radius:3px; text-align:center;">{$btnText}</a>
                </td>
              </tr>
            </table>

            <p style="margin:0 0 22px; text-align:center; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif; font-size:12px; color:#6B675D;">
              {$expiry}
            </p>

            <!-- alt link, styled like a produce ticket stub -->
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F7F3E8; border:1px dashed #D9CFAF; border-radius:3px;">
              <tr>
                <td style="padding:12px 16px;">
                  <p style="margin:0 0 5px; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif; font-size:11.5px; color:#8A8670;">{$altLine}</p>
                  <p style="margin:0; word-break:break-all; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif; font-size:11.5px;"><a href="{$actionUrl}" style="color:#1F3A2A;">{$actionUrl}</a></p>
                </td>
              </tr>
            </table>

            <p style="margin:22px 0 0; padding-top:18px; border-top:1px solid #EFEAE0; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif; font-size:12px; line-height:1.5; color:#6B675D;">
              {$ignoreLine}
            </p>

          </td>
        </tr>

        <!-- footer -->
        <tr>
          <td align="center" style="padding:22px 10px 6px;">
            <table role="presentation" cellpadding="0" cellspacing="0">
              <tr>
                <td class="stack" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif; font-size:12px; color:#8A8670;">
                  {$appName}
                </td>
                <td class="stack-spacer" style="padding:0 8px; font-size:12px; color:#C9C2A9;">&nbsp;&middot;&nbsp;</td>
                <td class="stack" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif; font-size:12px;">
                  <a href="tel:{$telHref}" style="color:#1F3A2A;">{$phone}</a>
                </td>
                <td class="stack-spacer" style="padding:0 8px; font-size:12px; color:#C9C2A9;">&nbsp;&middot;&nbsp;</td>
                <td class="stack" style="font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif; font-size:12px;">
                  <a href="https://wa.me/{$whatsapp}" style="color:#1F3A2A;">WhatsApp</a>
                </td>
              </tr>
            </table>
          </td>
        </tr>

        <tr>
          <td align="center" style="padding:10px 0 0;">
            <p style="margin:0; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif; font-size:11px; color:#B4AF9A;">&copy; 2026 {$appName}. All rights reserved.</p>
          </td>
        </tr>

      </table>

    </td>
  </tr>
</table>
</body>
</html>


HTML;
}

/**
 * Send an email via SMTP.
 *
 * @param string $to       Recipient email address
 * @param string $subject  Email subject
 * @param string $body     Plain-text email body
 * @param string $htmlBody Optional HTML email body (if null, $body is used as plain text)
 * @param string $fromName Sender name (default: APP_NAME)
 * @return array{success: bool, message: string, log_line: string}
 */
function sendSmtpMail(
    string $to,
    string $subject,
    string $body,
    ?string $htmlBody = null,
    string $fromName = ''
): array {
    $fromName = $fromName ?: APP_NAME;
    $log = [];

    try {
        $mail = new PHPMailer(true);

        // ── SMTP Configuration ────────────────────────────────────
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $encryption = SMTP_PORT == 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->SMTPSecure = $encryption;
        $mail->Port       = SMTP_PORT;

        // ── Sender & Recipient ────────────────────────────────────
        $fromEmail = defined('SMTP_FROM') && SMTP_FROM ? SMTP_FROM : SMTP_USER;
        $mail->setFrom($fromEmail, $fromName);
        $mail->addReplyTo($fromEmail, $fromName);
        $mail->addAddress($to);

        // ── Content ───────────────────────────────────────────────
        if ($htmlBody) {
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body    = $htmlBody;
            $mail->AltBody = $body; // Plain-text fallback
        } else {
            $mail->isHTML(false);
            $mail->Subject = $subject;
            $mail->Body    = $body;
        }

        $mail->send();

        $log = [
            'success'  => true,
            'message'  => 'Email sent successfully.',
            'log_line' => date('Y-m-d H:i:s')
                . " | TO: {$to}"
                . " | SMTP: YES"
                . " | Subject: {$subject}",
        ];

    } catch (PHPMailerException $e) {
        $error = $mail->ErrorInfo ?: $e->getMessage();
        $log = [
            'success'  => false,
            'message'  => $error,
            'log_line' => date('Y-m-d H:i:s')
                . " | TO: {$to}"
                . " | SMTP: FAILED"
                . " | ERROR: {$error}",
        ];
    } catch (Exception $e) {
        $log = [
            'success'  => false,
            'message'  => $e->getMessage(),
            'log_line' => date('Y-m-d H:i:s')
                . " | TO: {$to}"
                . " | SMTP: FAILED"
                . " | ERROR: " . $e->getMessage(),
        ];
    }

    // Always log the result
    file_put_contents(
        BASEPATH . '/mail-log.txt',
        $log['log_line'] . "\n",
        FILE_APPEND
    );

    return $log;
}

/**
 * One simple, tidy HTML email: a heading, small label/value rows, optional list and text blocks, one button.
 * Same look as the other FreshSupply emails (cream page, white card, forest green).
 *
 * @param array $blocks each: ['title'=>?string, 'rows'=>[[label, value, ?linkUrl]], 'list'=>[string], 'text'=>string]
 * @param array|null $button ['Open in admin', 'https://...']
 */
function fs_email_html(string $heading, string $preheader, array $blocks, ?array $button = null, string $footer = ''): string {
    $e = fn($v) => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    $font = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,sans-serif";
    $out = '';
    foreach ($blocks as $b) {
        if (!empty($b['title'])) $out .= '<p style="margin:20px 0 8px;font:700 11px/1 ' . $font . ';letter-spacing:.08em;text-transform:uppercase;color:#6B675D">' . $e($b['title']) . '</p>';
        if (!empty($b['rows'])) {
            $out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-top:1px solid #E3DBC9">';
            foreach ($b['rows'] as $r) {
                $val = $e($r[1]);
                if (!empty($r[2])) $val = '<a href="' . $e($r[2]) . '" style="color:#3E6B4B;text-decoration:underline">' . $val . '</a>';
                $out .= '<tr><td width="34%" valign="top" style="padding:9px 10px 9px 0;border-bottom:1px solid #E3DBC9;font:13px/1.4 ' . $font . ';color:#6B675D">' . $e($r[0]) . '</td>'
                      . '<td valign="top" style="padding:9px 0;border-bottom:1px solid #E3DBC9;font:600 14px/1.45 ' . $font . ';color:#1C1B18">' . $val . '</td></tr>';
            }
            $out .= '</table>';
        }
        if (!empty($b['list'])) {
            $out .= '<ul style="margin:0;padding:0 0 0 18px;font:14px/1.7 ' . $font . ';color:#1C1B18">';
            foreach ($b['list'] as $li) $out .= '<li>' . $e($li) . '</li>';
            $out .= '</ul>';
        }
        if (isset($b['text']) && $b['text'] !== '') {
            $out .= '<div style="padding:12px 14px;background:#F4EFE6;border-radius:10px;font:14px/1.6 ' . $font . ';color:#1C1B18">' . nl2br($e($b['text'])) . '</div>';
        }
    }
    $btn = '';
    if ($button) {
        $btn = '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 4px"><tr><td style="background:#1F3A2A;border-radius:10px">'
             . '<a href="' . $e($button[1]) . '" style="display:inline-block;padding:12px 22px;font:700 14px/1 ' . $font . ';color:#FFFFFF;text-decoration:none">' . $e($button[0]) . '</a></td></tr></table>';
    }
    $foot = $footer !== '' ? '<p style="margin:18px 0 0;font:12px/1.5 ' . $font . ';color:#6B675D">' . $e($footer) . '</p>' : '';
    return '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><title>' . $e($heading) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#F4EFE6">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;font-size:1px;color:#F4EFE6">' . $e($preheader) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4EFE6"><tr><td align="center" style="padding:24px 12px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="width:100%;max-width:520px">'
        . '<tr><td style="padding:0 4px 12px;font:italic 700 18px/1 Georgia,serif;color:#1F3A2A">' . $e(defined('APP_NAME') ? APP_NAME : 'FreshSupply') . '</td></tr>'
        . '<tr><td style="background:#FFFFFF;border:1px solid #E3DBC9;border-radius:14px;padding:24px 22px;word-break:break-word;overflow-wrap:anywhere">'
        . '<h1 style="margin:0 0 4px;font:700 20px/1.3 ' . $font . ';color:#1F3A2A">' . $e($heading) . '</h1>'
        . $out . $btn . $foot
        . '</td></tr></table></td></tr></table></body></html>';
}
