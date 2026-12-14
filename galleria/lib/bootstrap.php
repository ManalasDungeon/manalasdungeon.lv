<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
define('DATA_DIR', APP_ROOT . '/data');
define('MEDIA_DIR', APP_ROOT . '/media');
define('IMPORT_DIR', APP_ROOT . '/import');

$GLOBALS['CFG'] = require APP_ROOT . '/config.php';

function cfg(string $key, $default = null)
{
    return $GLOBALS['CFG'][$key] ?? $default;
}

date_default_timezone_set((string) cfg('timezone', 'Europe/Helsinki'));

require __DIR__ . '/store.php';
require __DIR__ . '/i18n.php';

if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: SAMEORIGIN');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; "
        . "script-src 'self' https://cdn.jsdelivr.net; "
        . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
        . "font-src 'self'; connect-src 'self'; "
        . "object-src 'none'; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
}

/* ---------- yleiset apurit ---------- */

function h($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Sama istunto kuin muulla sivustolla (passkey/lib.php): ylläpitoon pääsee vain passkeyllä
 * kirjautuneena, eikä galleriassa ole omaa ylläpitäjän salasanaa.
 */
require_once dirname(APP_ROOT) . '/passkey/lib.php';

function start_session(): void
{
    pk_session();
}

function csrf_token(): string
{
    if (empty($_SESSION['galleria_csrf'])) {          // oma avain: ei sekoitu muiden lomakkeiden tunnisteeseen
        $_SESSION['galleria_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['galleria_csrf'];
}

function csrf_check($token): bool
{
    return is_string($token) && !empty($_SESSION['galleria_csrf']) && hash_equals($_SESSION['galleria_csrf'], $token);
}

/* ---------- salasanat ja lukitus ---------- */

function auth_get(): array
{
    $a = store_read('auth', []);
    if (empty($a['salt'])) {
        $a = store_update('auth', function (array &$d) {
            if (empty($d['salt'])) {
                $d['salt'] = bin2hex(random_bytes(16));
            }
            return $d;
        });
    }
    return $a;
}

function pw_hash(string $pw): string
{
    return password_hash($pw, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
}

function hash_tag(string $hash): string
{
    return substr(hash('sha256', $hash), 0, 16);
}

/** Ylläpitäjä = passkeyllä kirjautunut istunto (sama kuin sivuston muu ylläpito). */
function is_admin(): bool
{
    return pk_is_authenticated();
}

function gallery_protected(): bool
{
    return !empty(auth_get()['gallery_hash']);
}

function gallery_unlocked(): bool
{
    if (!gallery_protected() || is_admin()) {
        return true;
    }
    return ($_SESSION['gallery_ok'] ?? '') === hash_tag(auth_get()['gallery_hash']);
}

function client_key(string $scope): string
{
    return hash('sha256', $scope . '|' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . auth_get()['salt']);
}

/** Montako sekuntia lukitusta on jäljellä (0 = ei lukittu). */
function lock_seconds_left(string $scope): int
{
    $a = store_read('attempts', []);
    $until = (int) ($a[client_key($scope)]['until'] ?? 0);
    return max(0, $until - time());
}

function lock_register_fail(string $scope): void
{
    $k = client_key($scope);
    $max = max(1, (int) cfg('max_login_attempts', 5));
    $mins = max(1, (int) cfg('lockout_minutes', 15));
    store_update('attempts', function (array &$a) use ($k, $max, $mins) {
        $now = time();
        foreach ($a as $kk => $v) {          // siivotaan vanhat
            if (($v['last'] ?? 0) < $now - 86400 && ($v['until'] ?? 0) < $now) {
                unset($a[$kk]);
            }
        }
        $e = $a[$k] ?? ['n' => 0, 'until' => 0, 'last' => 0];
        if ($e['until'] && $e['until'] < $now) {
            $e = ['n' => 0, 'until' => 0, 'last' => 0];
        }
        $e['n']++;
        $e['last'] = $now;
        if ($e['n'] >= $max) {
            $e['until'] = $now + $mins * 60;
            $e['n'] = 0;
        }
        $a[$k] = $e;
    });
    usleep(random_int(300000, 900000));
}

function lock_reset(string $scope): void
{
    $k = client_key($scope);
    store_update('attempts', function (array &$a) use ($k) {
        unset($a[$k]);
    });
}
