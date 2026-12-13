<?php
/**
 * MSGR lead endpoint — receives the contact form / quiz (JSON POST).
 * 1) saves the lead in the database (admin panel → Заявки), so nothing is ever lost;
 * 2) forwards it to Telegram and/or email.
 * Protection: honeypot, time trap, Cloudflare Turnstile (once keys are set), real phone numbers only
 * (checked per country), one request per email/phone, 5 requests / 10 min per visitor.
 * Settings: api/config.php (copy from config.example.php).
 */
declare(strict_types=1);
require __DIR__ . '/inc/bootstrap.php';
require __DIR__ . '/inc/antispam.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');

function out(int $code, array $body): void { http_response_code($code); echo json_encode($body, JSON_UNESCAPED_UNICODE); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['ok' => false, 'error' => 'method']);
if (!msgr_configured()) out(500, ['ok' => false, 'error' => 'not_configured']);
$cfg = msgr_config();

// Only accept requests from our own site
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin && !in_array($origin, $cfg['allowed_origins'], true)) out(403, ['ok' => false, 'error' => 'origin']);

$raw = file_get_contents('php://input', false, null, 0, 20000);
$d = json_decode($raw ?: '[]', true);
if (!is_array($d)) $d = $_POST;

// Honeypot: bots fill the hidden "website" field
if (!empty($d['website'])) out(200, ['ok' => true]);

// Time trap: a person needs more than 2 seconds to fill in a form (bots submit instantly)
if (isset($d['t']) && is_numeric($d['t']) && (int) $d['t'] < 2000) out(200, ['ok' => true]);

$lang = clean_str($d['lang'] ?? 'ru', 5);
$form = clean_str($d['form'] ?? 'contacts', 20);
if (!isset(FORMS[$form])) $form = 'contacts';
$lead = [
    'form'     => $form,
    'name'     => clean_str($d['name'] ?? '', 120),
    'lastname' => clean_str($d['lastname'] ?? '', 120),
    'email'    => clean_str($d['email'] ?? '', 200),
    'phone'    => clean_str($d['phone'] ?? '', 40),
    'message'  => clean_str($d['message'] ?? '', 3000),
    'source'   => clean_str($d['source'] ?? FORMS[$form], 80),
    'page'     => clean_str($d['page'] ?? '', 200),
    'lang'     => isset(LANG_NAMES[$lang]) ? $lang : 'ru',
    'messenger'  => isset(MESSENGERS[$d['messenger'] ?? '']) ? $d['messenger'] : '',
    'study_year' => preg_match('/^(20\d\d|unknown)$/', (string) ($d['study_year'] ?? '')) ? (string) $d['study_year'] : '',
    'budget'     => isset(BUDGETS[$d['budget'] ?? '']) ? $d['budget'] : '',
    'referrer'   => clean_str($d['referrer'] ?? '', 200),
    'landing'    => clean_str($d['landing'] ?? '', 200),
];
foreach (array_merge(UTM_KEYS, ['gclid', 'yclid', 'fbclid']) as $k) $lead[$k] = clean_str($d[$k] ?? '', 200);
if ($lead['utm_source'] === '') $lead['utm_source'] = 'direct';

// Validation: each form has its own required fields
$emailOk = filter_var($lead['email'], FILTER_VALIDATE_EMAIL) !== false;
$bad = $lead['name'] === '' || empty($d['consent']);
if ($form === 'parents') {
    $bad = $bad || $lead['phone'] === '' || $lead['messenger'] === '' || $lead['study_year'] === '';
} else {
    $bad = $bad || !$emailOk;
}
if ($lead['email'] !== '' && !$emailOk) $bad = true;
if ($bad) out(422, ['ok' => false, 'error' => 'validation']);

// Phone: must be a real number for its country (fake ones like +30 690 000 0000 are refused).
// The contact forms' field is "phone / messenger" and optional: a username such as @name is kept as text.
if ($lead['phone'] !== '') {
    $isHandle = $form !== 'parents' && preg_match('/[^\d\s+\-().]/u', $lead['phone']) && strlen(phone_digits($lead['phone'])) < 7;
    if (!$isHandle) {
        $norm = phone_check($lead['phone'], $lead['lang']);
        if ($norm === null) out(422, ['ok' => false, 'error' => 'phone']);
        $lead['phone'] = $norm;
    }
}

// Bot check (Cloudflare Turnstile)
if (!turnstile_ok(clean_str($d['cf_token'] ?? '', 2048))) out(403, ['ok' => false, 'error' => 'bot']);

$saved = false;
try {
    $pdo = db();
    // Rate limit: 5 leads / 10 minutes per visitor (also protects the cost-per-lead numbers from junk)
    // One request per person: the same email or phone cannot send a second request
    if (lead_exists($pdo, $lead['email'], $lead['phone'])) out(409, ['ok' => false, 'error' => 'duplicate']);

    $ih = ip_hash();
    $st = $pdo->prepare('SELECT COUNT(*) FROM leads WHERE ip_hash = ? AND created_at > ?');
    $st->execute([$ih, date('Y-m-d H:i:s', time() - 600)]);
    if ((int) $st->fetchColumn() >= 5) out(429, ['ok' => false, 'error' => 'rate']);

    $row = $lead + ['created_at' => now_str(), 'ip_hash' => $ih];
    $cols = array_keys($row);
    $st = $pdo->prepare('INSERT INTO leads (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')');
    $st->execute(array_values($row));
    $lead['id'] = (int) $pdo->lastInsertId();
    $saved = true;
} catch (Throwable $e) {
    error_log('MSGR lead DB error: ' . $e->getMessage());
}

$sent = notify_lead($lead);
if ($saved && $sent) {
    db()->prepare('UPDATE leads SET notified = 1 WHERE id = ?')->execute([$lead['id']]);
}

// The visitor sees success if the lead is safely stored OR was delivered.
out(($saved || $sent) ? 200 : 502, ['ok' => $saved || $sent, 'id' => $saved ? $lead['id'] : null]);
