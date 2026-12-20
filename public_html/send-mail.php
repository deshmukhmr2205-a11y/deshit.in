<?php
/**
 * DeshIT - Contact form handler
 * Receives POST from index.html and emails it to info@deshit.in
 * Supports an optional CV attachment (PDF / DOC / DOCX, max 5 MB).
 * Requires PHP 7.4+ (tested for 8.1)
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

// ---------------- SETTINGS ----------------
const TO_EMAIL   = 'info@deshit.in';
// IMPORTANT: must be a real mailbox on YOUR domain, otherwise mail goes to spam
const FROM_EMAIL = 'no-reply@deshit.in';
const FROM_NAME  = 'DeshIT Website';
const CV_MAX_BYTES = 5 * 1024 * 1024; // 5 MB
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
if (empty($_POST) && empty($_FILES)) {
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

$name        = clean_line($_POST['name'] ?? '');
$email       = clean_line($_POST['email'] ?? '');
$phone       = clean_line($_POST['phone'] ?? '');
$service     = clean_line($_POST['service'] ?? 'General Inquiry');
$appliedRole = clean_line($_POST['role'] ?? '');
$subject     = clean_line($_POST['subject'] ?? '');
$message     = trim(strip_tags($_POST['message'] ?? ''));

// Validate
$missing = [];
foreach (['name' => $name, 'email' => $email, 'subject' => $subject, 'message' => $message] as $field => $value) {
    if ($value === '') {
        $missing[] = $field;
    }
}
if ($missing) {
    respond(false, 'please fill in all required fields.', 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(false, 'please enter a valid email address.', 422);
}
if (mb_strlen($name) > 100 || mb_strlen($appliedRole) > 150 || mb_strlen($subject) > 200 || mb_strlen($message) > 5000) {
    respond(false, 'one of the fields is too long.', 422);
}

/**
 * Resolve a clean role label for job applications from hidden role or subject line.
 */
function resolve_job_role(string $appliedRole, string $subject): string
{
    if ($appliedRole !== '') {
        return $appliedRole;
    }
    if (stripos($subject, 'Job Application:') === 0) {
        $extracted = trim(substr($subject, strlen('Job Application:')));
        if ($extracted !== '') {
            return $extracted;
        }
    }
    return 'the open position';
}

/**
 * Send an automatic acknowledgment email to the applicant or inquirer.
 */
function send_auto_reply(
    string $name,
    string $email,
    string $phone,
    string $service,
    string $subject,
    string $appliedRole,
    bool $hasCv
): bool {
    $isCareer = ($service === 'Career Application');

    if ($isCareer) {
        $roleLabel    = resolve_job_role($appliedRole, $subject);
        $replyFrom    = 'DeshIT Recruitment';
        $replySubject = 'Thank You for Applying at DeshIT — Application Received';

        $replyBody  = "Dear {$name},\n\n";
        $replyBody .= "Thank you for applying for the position of \"{$roleLabel}\" at DeshIT IT Solutions.\n\n";
        $replyBody .= "We have successfully received your application" . ($hasCv ? " along with your attached CV" : "") . ". ";
        $replyBody .= "Our recruitment team will carefully review your profile and reach out to you if your qualifications and experience match our current requirements.\n\n";
        $replyBody .= "Application Summary:\n";
        $replyBody .= "------------------------------------------------\n";
        $replyBody .= "Position:     {$roleLabel}\n";
        $replyBody .= "Email:        {$email}\n";
        $replyBody .= "Phone:        " . ($phone !== '' ? $phone : 'N/A') . "\n";
        $replyBody .= "CV Attached:  " . ($hasCv ? 'Yes' : 'No') . "\n";
        $replyBody .= "------------------------------------------------\n\n";
        $replyBody .= "If you have any questions or additional details to share, feel free to reply to this email or write to us at " . TO_EMAIL . ".\n\n";
        $replyBody .= "Best regards,\n";
        $replyBody .= "DeshIT Recruitment Team\n";
        $replyBody .= "DeshIT IT Solutions\n";
        $replyBody .= "https://deshit.in | " . TO_EMAIL . "\n";
    } else {
        $replyFrom    = 'DeshIT IT Solutions';
        $replySubject = 'Thank You for Contacting DeshIT — Inquiry Received';

        $replyBody  = "Dear {$name},\n\n";
        $replyBody .= "Thank you for reaching out to DeshIT IT Solutions.\n\n";
        $replyBody .= "We have received your inquiry regarding \"{$service}\" and our consulting team will review your message and respond shortly.\n\n";
        $replyBody .= "Inquiry Summary:\n";
        $replyBody .= "------------------------------------------------\n";
        $replyBody .= "Service Area: {$service}\n";
        $replyBody .= "Subject:      {$subject}\n";
        $replyBody .= "Email:        {$email}\n";
        $replyBody .= "Phone:        " . ($phone !== '' ? $phone : 'N/A') . "\n";
        $replyBody .= "------------------------------------------------\n\n";
        $replyBody .= "For urgent matters, you may also reach us directly at " . TO_EMAIL . ".\n\n";
        $replyBody .= "Best regards,\n";
        $replyBody .= "DeshIT Team\n";
        $replyBody .= "DeshIT IT Solutions\n";
        $replyBody .= "https://deshit.in | " . TO_EMAIL . "\n";
    }

    $replyHeaders = [
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'From: ' . $replyFrom . ' <' . FROM_EMAIL . '>',
        'Reply-To: ' . $replyFrom . ' <' . TO_EMAIL . '>',
        'Auto-Submitted: auto-replied',
        'X-Mailer: PHP/' . PHP_VERSION,
    ];

    $encodedReplySubject = '=?UTF-8?B?' . base64_encode($replySubject) . '?=';
    return mail($email, $encodedReplySubject, $replyBody, implode("\r\n", $replyHeaders), '-f' . FROM_EMAIL);
}

// ---------------- Optional CV attachment ----------------
$cvName = '';
$cvData = null;
$cvMime = '';

if (!empty($_FILES['cv']) && (int) ($_FILES['cv']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $file = $_FILES['cv'];

    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        if (in_array((int) $file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            respond(false, 'your CV file is too large (maximum 5 MB).', 422);
        }
        respond(false, 'your CV could not be uploaded. Please try again.', 422);
    }
    if ((int) $file['size'] > CV_MAX_BYTES) {
        respond(false, 'your CV file is too large (maximum 5 MB).', 422);
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        respond(false, 'your CV could not be uploaded. Please try again.', 422);
    }

    // Safe file name (letters, numbers, dot, dash, underscore only)
    $cvName = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) $file['name']));
    $ext    = strtolower(pathinfo($cvName, PATHINFO_EXTENSION));
    $types  = [
        'pdf'  => 'application/pdf',
        'doc'  => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ];
    if (!isset($types[$ext])) {
        respond(false, 'please upload your CV as a PDF, DOC or DOCX file.', 422);
    }

    // Check the real file signature, not just the name
    $data = file_get_contents($file['tmp_name']);
    if ($data === false || $data === '') {
        respond(false, 'your CV could not be read. Please try again.', 422);
    }
    $head = substr($data, 0, 8);
    if ($ext === 'pdf') {
        $valid = strncmp($head, '%PDF', 4) === 0;
    } elseif ($ext === 'docx') {
        $valid = strncmp($head, 'PK', 2) === 0;
    } else { // legacy .doc
        $valid = strncmp($head, "\xD0\xCF\x11\xE0", 4) === 0;
    }
    if (!$valid) {
        respond(false, 'please upload your CV as a PDF, DOC or DOCX file.', 422);
    }

    $cvData = $data;
    $cvMime = $types[$ext];
}

// ---------------- Build email ----------------
$mailSubject = $subject . ' [via DeshIT Web Portal]';

$body  = "New message from the DeshIT website contact form\n";
$body .= "------------------------------------------------\n";
$body .= "Name:         {$name}\n";
$body .= "Email:        {$email}\n";
$body .= "Phone:        " . ($phone !== '' ? $phone : 'N/A') . "\n";
$body .= "Service Area: {$service}\n";
if ($service === 'Career Application') {
    $body .= 'Applied Role: ' . resolve_job_role($appliedRole, $subject) . "\n";
}
$body .= 'CV:           ' . ($cvData !== null ? "attached ({$cvName})" : 'not attached') . "\n\n";
$body .= "Message:\n{$message}\n\n";
$body .= "------------------------------------------------\n";
$body .= 'Sent: ' . date('d M Y, h:i A') . "\n";
$body .= 'IP:   ' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . "\n";

// Reply-To name must not contain characters that break the header
$replyName = trim(str_replace(['<', '>', '"', ',', ';'], '', $name));

$headers = [
    'MIME-Version: 1.0',
    'From: ' . FROM_NAME . ' <' . FROM_EMAIL . '>',
    'Reply-To: ' . $replyName . ' <' . $email . '>',   // so you can hit "Reply" to answer the visitor
    'X-Mailer: PHP/' . PHP_VERSION,
];

if ($cvData !== null) {
    // multipart email: text + attachment
    $boundary = 'deshit_' . bin2hex(random_bytes(12));
    $headers[] = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';

    $crlfBody = str_replace("\n", "\r\n", str_replace("\r\n", "\n", $body));

    $mailBody  = '--' . $boundary . "\r\n";
    $mailBody .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $mailBody .= "Content-Transfer-Encoding: 8bit\r\n\r\n";
    $mailBody .= $crlfBody . "\r\n";
    $mailBody .= '--' . $boundary . "\r\n";
    $mailBody .= 'Content-Type: ' . $cvMime . '; name="' . $cvName . '"' . "\r\n";
    $mailBody .= "Content-Transfer-Encoding: base64\r\n";
    $mailBody .= 'Content-Disposition: attachment; filename="' . $cvName . '"' . "\r\n\r\n";
    $mailBody .= chunk_split(base64_encode($cvData));
    $mailBody .= '--' . $boundary . '--' . "\r\n";
} else {
    $headers[] = 'Content-Type: text/plain; charset=UTF-8';
    $mailBody  = $body;
}

// Encode subject so special characters work
$encodedSubject = '=?UTF-8?B?' . base64_encode($mailSubject) . '?=';

$sent = mail(TO_EMAIL, $encodedSubject, $mailBody, implode("\r\n", $headers), '-f' . FROM_EMAIL);

if ($sent) {
    $_SESSION['last_sent'] = time();

    $autoReplySent = send_auto_reply(
        $name,
        $email,
        $phone,
        $service,
        $subject,
        $appliedRole,
        $cvData !== null
    );
    if (!$autoReplySent) {
        error_log('DeshIT contact form: auto-reply mail() failed for ' . $email);
    }

    $successMsg = $autoReplySent
        ? 'Your submission has been sent to DeshIT. A confirmation email has also been sent to your address.'
        : 'Your submission has been sent to DeshIT. We will get back to you shortly.';
    respond(true, $successMsg);
}

error_log('DeshIT contact form: mail() failed for ' . $email);
respond(false, 'we could not send your message right now. Please email us directly at info@deshit.in.', 500);
