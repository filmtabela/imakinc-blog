<?php
// Receives enquiries from the Latha Jandhyala consultation page.
// 1) validates, 2) logs to a CSV outside the web root, 3) emails the lead to IMAK,
// 4) shows a thank-you page with a WhatsApp button to Latha pre-filled with the reference code.
header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('Method not allowed'); }
if (!empty($_POST['website'])) { exit; } // honeypot: bots fill this hidden field

function clean($v, $max) {
    $v = trim(strip_tags((string)$v));
    $v = preg_replace('/[\r\n]+/', ' ', $v);
    return mb_substr($v, 0, $max);
}

$name    = clean($_POST['name'] ?? '', 80);
$phone   = preg_replace('/[^0-9+]/', '', (string)($_POST['whatsapp'] ?? ''));
$country = clean($_POST['country'] ?? '', 60);
$topic   = clean($_POST['topic'] ?? '', 80);
$pref    = clean($_POST['pref'] ?? '', 120);
$consent = ($_POST['consent'] ?? '') === 'yes';

$topics = ['Horoscope analysis','Marriage and compatibility matching','Yearly predictions','Career and business guidance','Newborn chart and naming','Something else'];
if (!in_array($topic, $topics, true)) { $topic = 'Something else'; }

$digits = preg_replace('/\D/', '', $phone);
if ($name === '' || strlen($digits) < 8 || strlen($digits) > 15 || $country === '' || !$consent) {
    http_response_code(400);
    exit('<p style="font-family:sans-serif;padding:24px">Please go back and fill in your name, WhatsApp number with country code, country, and tick the consent box.</p>');
}

$dir = dirname(__DIR__) . '/leads';
if (!is_dir($dir)) { @mkdir($dir, 0750, true); }

// simple rate limit: 6 submissions per IP per hour
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$rl = $dir . '/rl-' . md5($ip) . '.txt';
$hits = [];
if (is_file($rl)) { $hits = array_filter(array_map('intval', file($rl, FILE_IGNORE_NEW_LINES)), function ($t) { return $t > time() - 3600; }); }
if (count($hits) >= 6) { http_response_code(429); exit('Too many requests. Please try again later.'); }
$hits[] = time();
@file_put_contents($rl, implode("\n", $hits));

$ref = 'IMAK-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 5));
$when = gmdate('Y-m-d H:i') . ' UTC';

$f = @fopen($dir . '/latha-leads.csv', 'a');
if ($f) {
    fputcsv($f, [$when, $ref, $name, $phone, $country, $topic, $pref, 'new']);
    fclose($f);
}

$waText = "Hi Latha, I am $name. I enquired through IMAK (Ref $ref) about: $topic.";
$body  = "New consultation enquiry for Latha Jandhyala\n\n";
$body .= "Reference: $ref\nTime: $when\nName: $name\nWhatsApp: $phone\nCountry: $country\nTopic: $topic\nPreferred time: " . ($pref ?: '-') . "\n";
$body .= "Consent to share details with Latha: yes\n\n";
$body .= "--- Paste this to Latha on WhatsApp ---\n";
$body .= "New enquiry (Ref $ref)\nName: $name\nWhatsApp: $phone\nCountry: $country\nTopic: $topic\nPreferred time: " . ($pref ?: '-') . "\n";

$headers = "From: IMAK Inc <info@imakinc.com>\r\nReply-To: info@imakinc.com\r\nContent-Type: text/plain; charset=utf-8";
$mailOk = @mail('info@imakinc.com, theplatinumcapital@gmail.com', "New Latha lead $ref", $body, $headers);

$wa = 'https://wa.me/918897440088?text=' . rawurlencode($waText);
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Thank you | IMAK Inc</title>
<style>body{font-family:'Segoe UI',Arial,sans-serif;background:#FBF7EE;color:#1B1530;margin:0;padding:40px 5%}
.box{max-width:560px;margin:0 auto;background:#fff;border:1px solid #E6DDCB;border-radius:12px;padding:32px}
h1{font-size:1.6rem;margin:0 0 12px}p{color:#6A6277;line-height:1.7}
.b{display:inline-block;margin-top:8px;padding:13px 24px;border-radius:8px;background:#1f9d55;color:#fff;text-decoration:none;font-weight:600}
.r{background:#F1E9D8;border-radius:8px;padding:10px 14px;margin:14px 0;font-weight:600}</style></head>
<body><div class="box">
<h1>Thank you, <?php echo htmlspecialchars($name, ENT_QUOTES, 'UTF-8'); ?>.</h1>
<p>Your details have been passed on so Latha Jandhyala can reach you on WhatsApp.</p>
<div class="r">Your reference: <?php echo htmlspecialchars($ref, ENT_QUOTES, 'UTF-8'); ?></div>
<p>To speak sooner, you can also message her directly. The reference is filled in for you.</p>
<a class="b" href="<?php echo htmlspecialchars($wa, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener">Message Latha on WhatsApp</a>
</div><!-- mail:<?php echo $mailOk ? 'accepted' : 'failed'; ?> --></body></html>
