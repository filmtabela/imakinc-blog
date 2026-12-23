<?php
// Receives talent-pool applications from careers.html.
// Saves the CV and a CSV row outside the web root and emails both to IMAK.
header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');

function out($code, $ok, $msg = '') { http_response_code($code); echo json_encode(['ok' => $ok, 'message' => $msg]); exit; }
function clean($k, $max) {
    $v = trim(strip_tags((string)($_POST[$k] ?? '')));
    $v = preg_replace('/[\r\n]+/', ' ', $v);
    return mb_substr($v, 0, $max);
}
// Stop spreadsheet formulas from running when the CSV is opened.
function cell($v) { return ($v !== '' && strpos("=+-@\t", $v[0]) !== false) ? "'" . $v : $v; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { out(405, false, 'Method not allowed'); }
if (!empty($_POST['website'])) { out(200, true); } // honeypot

$d = [];
foreach (['name'=>80,'email'=>120,'phone'=>20,'city'=>60,'role'=>60,'skills'=>200,'exp'=>5,'ctc'=>40,'ectc'=>40,'notice'=>20,'linkedin'=>200] as $k => $max) { $d[$k] = clean($k, $max); }
$digits = preg_replace('/\D/', '', $d['phone']);
if ($d['name'] === '' || !filter_var($d['email'], FILTER_VALIDATE_EMAIL) || strlen($digits) < 8 || strlen($digits) > 15) { out(400, false, 'Please check your name, email and mobile number.'); }
if (($_POST['consent'] ?? '') !== 'yes') { out(400, false, 'Please tick the consent box.'); }

$cv = $_FILES['cv'] ?? null;
if (!$cv || $cv['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($cv['tmp_name']) || $cv['size'] > 4 * 1024 * 1024) { out(400, false, 'Please attach your CV (up to 4 MB).'); }
$ext = strtolower(pathinfo($cv['name'], PATHINFO_EXTENSION));
$magic = ['pdf' => '%PDF', 'doc' => "\xD0\xCF\x11\xE0", 'docx' => "PK\x03\x04"];
$data = file_get_contents($cv['tmp_name']);
if (!isset($magic[$ext]) || strncmp($data, $magic[$ext], 4) !== 0) { out(400, false, 'Please upload a PDF or Word file.'); }

$dir = dirname(__DIR__) . '/candidates';
if (!is_dir($dir)) { @mkdir($dir, 0750, true); }

// rate limit: 5 submissions per IP per hour
$rl = $dir . '/rl-' . md5($_SERVER['REMOTE_ADDR'] ?? 'unknown') . '.txt';
$hits = is_file($rl) ? array_filter(array_map('intval', file($rl, FILE_IGNORE_NEW_LINES)), function ($t) { return $t > time() - 3600; }) : [];
if (count($hits) >= 5) { out(429, false, 'Too many requests. Please try again later.'); }
$hits[] = time();
@file_put_contents($rl, implode("\n", $hits));

$ref = 'HR-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 6));
$file = $ref . '.' . $ext;
$saved = move_uploaded_file($cv['tmp_name'], "$dir/$file");
$when = gmdate('Y-m-d H:i') . ' UTC';
$f = @fopen($dir . '/candidates.csv', 'a');
if ($f) { fputcsv($f, array_map('cell', array_merge([$when, $ref], array_values($d), [$file, 'new']))); fclose($f); }

$text = "New talent-pool application ($ref)\n\n";
foreach ($d as $k => $v) { $text .= ucfirst($k) . ': ' . ($v === '' ? '-' : $v) . "\n"; }
$text .= "Consent: yes\nTime: $when\n";

$b = 'imak' . bin2hex(random_bytes(12));
$headers = "From: IMAK HR Services <info@imakinc.com>\r\nReply-To: {$d['email']}\r\nMIME-Version: 1.0\r\nContent-Type: multipart/mixed; boundary=\"$b\"";
$body = "--$b\r\nContent-Type: text/plain; charset=utf-8\r\n\r\n$text\r\n"
      . "--$b\r\nContent-Type: application/octet-stream; name=\"$file\"\r\nContent-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"$file\"\r\n\r\n"
      . chunk_split(base64_encode($data)) . "--$b--\r\n";
$ok = @mail('info@imakinc.com, theplatinumcapital@gmail.com', "HR application $ref: " . ($d['role'] ?: 'Other'), $body, $headers);

if (!$ok && !$saved) { out(500, false, 'Could not send. Please email your CV to info@imakinc.com.'); }
out(200, true);
