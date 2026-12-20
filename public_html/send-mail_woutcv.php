<?php
/**
 * DeshIT - Contact form handler
 * Receives POST from index.html and emails it to info@deshit.in
 * Requires PHP 7.4+ (tested for 8.1)
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

// ---------------- SETTINGS ----------------
const TO_EMAIL   = 'info@deshit.in';
// IMPORTANT: must be a real mailbox on YOUR domain, otherwise mail goes to spam
const FROM_EMAIL = 'no-reply@deshit.in';
const FROM_NAME  = 'DeshIT Website';
// ------------------------------------------

function respond(bool $success, string $message, int $code = 200): void
{
    http_response_code($code);
    echo json_encode(['success' => $success, 'message' => $message]);
    exit;
}

// Only accept POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond(false, 'Invalid request.', 405);
}

// Fallback: if PHP did not fill $_POST, parse the raw request body ourselves
if (empty($_POST)) {
    $raw = file_get_contents('php://input');
    if ($raw !== false && $raw !== '') {
        parse_str($raw, $parsed);
        if (is_array($parsed)) {
            $_POST = $parsed;
        }
    }
}

// Honeypot: bots fill this hidden field, humans don't
if (!empty($_POST['website'] ?? '')) {
    respond(true, 'Message sent.'); // pretend success, silently drop
}

// Simple rate limit: 1 message per 30 seconds per visitor
session_start();
if (isset($_SESSION['last_sent']) && (time() - $_SESSION['last_sent']) < 30) {
    respond(false, 'please wait a few seconds before sending another message.', 429);
}

// Clean + read fields (strip line breaks from single-line fields to stop header injection)
function clean_line(string $v): string
{
    return trim(preg_replace('/[\r\n]+/', ' ', strip_tags($v)));
}

$name    = clean_line($_POST['name'] ?? '');
$email   = clean_line($_POST['email'] ?? '');
$phone   = clean_line($_POST['phone'] ?? '');
$service = clean_line($_POST['service'] ?? 'General Inquiry');
$subject = clean_line($_POST['subject'] ?? '');
$message = trim(strip_tags($_POST['message'] ?? ''));

// Validate
$missing = [];
foreach (['name' => $name, 'email' => $email, 'subject' => $subject, 'message' => $message] as $field => $value) {
    if ($value === '') {
        $missing[] = $field;
    }
}
if ($missing) {
    // Diagnostic detail helps find server problems; remove the part after "required fields" once everything works
    respond(false, 'please fill in all required fields. (Server did not receive: ' . implode(', ', $missing)
        . ' | method=' . $_SERVER['REQUEST_METHOD'] . ' | fields received=' . count($_POST) . ')', 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(false, 'please enter a valid email address.', 422);
}
if (mb_strlen($name) > 100 || mb_strlen($subject) > 200 || mb_strlen($message) > 5000) {
    respond(false, 'one of the fields is too long.', 422);
}

// Build email
$mailSubject = $subject . ' [via DeshIT Web Portal]';

$body  = "New message from the DeshIT website contact form\n";
$body .= "------------------------------------------------\n";
$body .= "Name:         {$name}\n";
$body .= "Email:        {$email}\n";
$body .= "Phone:        " . ($phone !== '' ? $phone : 'N/A') . "\n";
$body .= "Service Area: {$service}\n\n";
$body .= "Message:\n{$message}\n\n";
$body .= "------------------------------------------------\n";
$body .= 'Sent: ' . date('d M Y, h:i A') . "\n";
$body .= 'IP:   ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . "\n";

$headers = [
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'From: ' . FROM_NAME . ' <' . FROM_EMAIL . '>',
    'Reply-To: ' . $name . ' <' . $email . '>',   // so you can hit "Reply" to answer the visitor
    'X-Mailer: PHP/' . PHP_VERSION,
];

// Encode subject so special characters work
$encodedSubject = '=?UTF-8?B?' . base64_encode($mailSubject) . '?=';

$sent = mail(TO_EMAIL, $encodedSubject, $body, implode("\r\n", $headers), '-f' . FROM_EMAIL);

if ($sent) {
    $_SESSION['last_sent'] = time();
    respond(true, 'Message sent successfully.');
}

error_log('DeshIT contact form: mail() failed for ' . $email);
respond(false, 'we could not send your message right now. Please email us directly at info@deshit.in.', 500);
