<?php
/**
 * Lead protection: real phone numbers only, one request per email/phone, Cloudflare Turnstile.
 * Used by api/lead.php.
 */
declare(strict_types=1);

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;

/** Country assumed when a number is typed without "+code", by site language. */
const LANG_REGION = ['ru' => 'RU', 'uk' => 'UA', 'kk' => 'KZ', 'en' => 'GR'];

/**
 * Obvious made-up digits: 6900000000, 9111111111, 1234567, 7654321, 5050505 …
 * $nsn = the number without country code and trunk prefix.
 */
function phone_is_junk(string $nsn): bool
{
    if (strlen($nsn) < 6) return true;
    if (preg_match('/(\d)\1{5,}/', $nsn)) return true;                 // 6+ same digits in a row
    $tail = substr($nsn, -7);
    if (count(array_unique(str_split($tail))) <= 2) return true;       // 0000001, 1212121
    if (str_contains('01234567890', $tail) || str_contains('09876543210', $tail)) return true; // 1234567
    return false;
}

/**
 * Checks a phone number for its country. Returns the number in international format
 * ("+30 694 277 0701"), or null if it is not a real, reachable number.
 */
function phone_check(string $raw, string $lang = 'ru'): ?string
{
    $raw = trim($raw);
    if ($raw === '' || !preg_match('/^\+?[\d\s\-().]{6,25}$/', $raw)) return null;
    $digits = preg_replace('/\D/', '', $raw);
    if (strlen($digits) < 7 || strlen($digits) > 15) return null;

    $lib = dirname(__DIR__) . '/vendor/autoload.php';
    if (!is_file($lib)) {
        // Library missing (vendor/ not uploaded): basic check only, and say so in the server log.
        error_log('MSGR: api/vendor missing, phone numbers get a basic check only');
        if (phone_is_junk($digits)) return null;
        return '+' . ltrim($digits, '+');
    }
    require_once $lib;
    $u = PhoneNumberUtil::getInstance();
    try {
        $n = $u->parse($raw, LANG_REGION[$lang] ?? 'RU');
    } catch (NumberParseException $e) {
        return null;
    }
    if (!$u->isValidNumber($n)) return null;
    $type = $u->getNumberType($n);
    $ok = [PhoneNumberType::MOBILE, PhoneNumberType::FIXED_LINE, PhoneNumberType::FIXED_LINE_OR_MOBILE, PhoneNumberType::VOIP];
    if (!in_array($type, $ok, true)) return null;                      // premium, toll-free, pagers …

    $nsn = $u->getNationalSignificantNumber($n);
    if (phone_is_junk($nsn)) return null;
    // The library's own sample numbers (e.g. +30 691 234 5678) are a favourite of form fillers
    $region = $u->getRegionCodeForNumber($n);
    foreach ([PhoneNumberType::MOBILE, PhoneNumberType::FIXED_LINE] as $t) {
        $ex = $u->getExampleNumberForType($region, $t);
        if ($ex && $u->getNationalSignificantNumber($ex) === $nsn) return null;
    }
    return $u->format($n, PhoneNumberFormat::INTERNATIONAL);
}

/** Digits only, for comparing numbers typed in different formats. */
function phone_digits(string $p): string
{
    return preg_replace('/\D/', '', $p) ?? '';
}

/** True if a lead with this email or phone is already in the database. */
function lead_exists(PDO $pdo, string $email, string $phone): bool
{
    if ($email !== '') {
        $st = $pdo->prepare('SELECT 1 FROM leads WHERE lower(trim(email)) = ? LIMIT 1');
        $st->execute([mb_strtolower(trim($email))]);
        if ($st->fetchColumn()) return true;
    }
    $d = phone_digits($phone);
    if (strlen($d) >= 7) {
        $expr = "replace(replace(replace(replace(replace(replace(phone,' ',''),'-',''),'(',''),')',''),'+',''),'.','')";
        $st = $pdo->prepare("SELECT 1 FROM leads WHERE $expr = ? LIMIT 1");
        $st->execute([$d]);
        if ($st->fetchColumn()) return true;
    }
    return false;
}

/**
 * Cloudflare Turnstile check. Off (always true) until 'turnstile_secret' is set in config.php.
 */
function turnstile_ok(string $token): bool
{
    $secret = (string) (msgr_config()['turnstile_secret'] ?? '');
    if ($secret === '') return true;
    if ($token === '' || strlen($token) > 2048) return false;
    $r = http_json('POST', 'https://challenges.cloudflare.com/turnstile/v0/siteverify', [
        'secret' => $secret, 'response' => $token, 'remoteip' => $_SERVER['REMOTE_ADDR'] ?? '',
    ]);
    if ($r['status'] === 0) {
        // Cloudflare unreachable: let the lead through rather than lose a real client
        error_log('MSGR: Turnstile siteverify unreachable: ' . ($r['error'] ?? ''));
        return true;
    }
    return ($r['body']['success'] ?? false) === true;
}
