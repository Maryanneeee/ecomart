<?php
// includes/mailer.php
require __DIR__ . '/PHPMailer/Exception.php';
require __DIR__ . '/PHPMailer/PHPMailer.php';
require __DIR__ . '/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// 1. DEFINE YOUR CREDENTIALS ONCE HERE
define('MAIL_HOST', 'smtp.gmail.com');
define('MAIL_USER', 'maryannerotich@gmail.com');
define('MAIL_PASS', 'meobbmygbsqskpqn'); // Your 16-digit App Password
define('MAIL_PORT', 587);

// ── VERIFICATION EMAIL FUNCTION ───────────────────────────────────────
function sendVerificationEmail($userEmail, $userName, $token)
{
  $mail = new PHPMailer(true);

  try {
    $mail->isSMTP();
    $mail->Host       = MAIL_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_USER;
    $mail->Password   = MAIL_PASS;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = MAIL_PORT;

    $mail->setFrom(MAIL_USER, 'EcoMart System');
    $mail->addAddress($userEmail, $userName);

    $verifyLink = APP_URL . "/pages/verify.php?token=" . $token;
    $mail->isHTML(true);
    $mail->Subject = 'Verify your EcoMart Account';
    $mail->Body    = "Hi {$userName},<br><br>Welcome to EcoMart! Please click the link below to verify your email address:<br><br><a href='{$verifyLink}'>{$verifyLink}</a>";

    $mail->send();
    return true;
  } catch (Exception $e) {
    return false;
  }
}

// ── PASSWORD RESET EMAIL FUNCTION ─────────────────────────────────────
function sendPasswordResetEmail($userEmail, $userName, $token)
{
  $mail = new PHPMailer(true);

  try {
    // Deep Debug Mode Turned On
    $mail->SMTPDebug = 0;

    $mail->isSMTP();
    $mail->Host       = MAIL_HOST;
    $mail->SMTPAuth   = true;
    $mail->Username   = MAIL_USER;
    $mail->Password   = MAIL_PASS;
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = MAIL_PORT;

    $mail->setFrom(MAIL_USER, 'EcoMart Security');
    $mail->addAddress($userEmail, $userName);

    $resetLink = APP_URL . "/pages/reset-password.php?token=" . $token;
    $mail->isHTML(true);
    $mail->Subject = 'Reset Your EcoMart Password';
    $mail->Body = "
            <h3>Hello {$userName},</h3>
            <p>We received a request to reset your EcoMart password.</p>
            <p>Click the link below to choose a new password. This link will expire in 1 hour.</p>
            <br>
            <a href='{$resetLink}' style='background-color:#00A651; color:white; padding:10px 20px; text-decoration:none; border-radius:5px;'>Reset Password</a>
            <br><br>
            <p>If you did not request this, you can safely ignore this email.</p>
        ";

    $mail->send();
    return true;
  } catch (Exception $e) {
    // Temporary debug line!
    die("Mail Error: " . $mail->ErrorInfo);
  }
}
