<?php
// Receives enquiries from the contact form on imakinc.com.
// Validates, logs to a CSV outside the web root, emails the enquiry to IMAK, replies with JSON.
header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

function out($code, $ok, $msg = '') { http_response_code($code); echo json_encode(['ok' => $ok, 'message' => $msg]); exit; }
function clean($v, $max) {
    $v = trim(strip_tags((string)$v));
    $v = preg_replace('/[\r\n]+/', ' ', $v);
    return mb_substr($v, 0, $max);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { out(405, false, 'Method not allowed'); }
if (!empty($_POST['website'])) { out(200, true); } // honeypot

$name     = clean($_POST['name'] ?? '', 80);
$phone    = preg_replace('/[^0-9+]/', '', (string)($_POST['phone'] ?? ''));
$email    = clean($_POST['email'] ?? '', 120);
$interest = clean($_POST['interest'] ?? '', 80);
$country  = clean($_POST['country'] ?? '', 60);
$message  = mb_substr(trim(strip_tags((string)($_POST['message'] ?? ''))), 0, 1500);

$digits = preg_replace('/\D/', '', $phone);
if ($name === '' || strlen($digits) < 8 || strlen($digits) > 15) { out(400, false, 'Please enter your name and phone number.'); }
if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) { $email = ''; }

$dir = dirname(__DIR__) . '/leads';
if (!is_dir($dir)) { @mkdir($dir, 0750, true); }

// simple rate limit: 6 submissions per IP per hour
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$rl = $dir . '/rl-c-' . md5($ip) . '.txt';
$hits = [];
if (is_file($rl)) { $hits = array_filter(array_map('intval', file($rl, FILE_IGNORE_NEW_LINES)), function ($t) { return $t > time() - 3600; }); }
if (count($hits) >= 6) { out(429, false, 'Too many requests. Please try again later.'); }
$hits[] = time();
@file_put_contents($rl, implode("\n", $hits));

$when = gmdate('Y-m-d H:i') . ' UTC';
$f = @fopen($dir . '/imak-enquiries.csv', 'a');
if ($f) { fputcsv($f, [$when, $name, $phone, $email, $interest, $country, $message, 'new']); fclose($f); }

$body  = "New enquiry from the imakinc.com contact form\n\n";
$body .= "Time: $when\nName: $name\nPhone: $phone\nEmail: " . ($email ?: '-') . "\nInterested in: " . ($interest ?: '-') . "\nCountry: " . ($country ?: '-') . "\n\nMessage:\n" . ($message ?: '-') . "\n";
$headers = "From: IMAK Inc <info@imakinc.com>\r\n" . ($email ? "Reply-To: $email\r\n" : "Reply-To: info@imakinc.com\r\n") . "Content-Type: text/plain; charset=utf-8";
$ok = @mail('info@imakinc.com, theplatinumcapital@gmail.com', "New IMAK enquiry: $name", $body, $headers);

if (!$ok && !$f) { out(500, false, 'Could not send.'); }
out(200, true);
