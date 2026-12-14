<?php

declare(strict_types=1);

/*
 * Tiny translation layer.
 * Texts are written in English in the code: t('Save hours').
 * app/lang/lt.php maps the English text to Lithuanian. A missing translation falls back to English.
 * Placeholders: t('Hello, {name}.', ['name' => $first]).
 */

/** The active interface language: the signed-in user's choice, else the visitor's choice, else Lithuanian. */
function currentLocale(): string
{
    $locales = appSettings()['locales'];
    $user = $_SESSION['user'] ?? null;
    if ($user && isset($locales[$user['locale'] ?? ''])) {
        return $user['locale'];
    }
    $guest = $_SESSION['guest_locale'] ?? ($_COOKIE['lang'] ?? '');
    return isset($locales[$guest]) ? $guest : appSettings()['default_locale'];
}

/** Remember a logged-out visitor's language choice (login page switch). */
function setGuestLocale(string $locale): void
{
    if (!isset(appSettings()['locales'][$locale])) {
        return;
    }
    $_SESSION['guest_locale'] = $locale;
    setcookie('lang', $locale, [
        'expires' => time() + 365 * 86400,
        'path' => '/',
        'secure' => isHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function translations(string $locale): array
{
    static $cache = [];
    if (!isset($cache[$locale])) {
        $file = __DIR__ . '/lang/' . $locale . '.php';
        $cache[$locale] = is_file($file) ? require $file : [];
    }
    return $cache[$locale];
}

function t(string $text, array $params = [], ?string $locale = null): string
{
    $locale ??= function_exists('currentLocale') && session_status() !== PHP_SESSION_NONE ? currentLocale() : appSettings()['default_locale'];
    $translated = $locale === 'en' ? $text : (translations($locale)[$text] ?? $text);
    foreach ($params as $key => $value) {
        $translated = str_replace('{' . $key . '}', (string)$value, $translated);
    }
    return $translated;
}

/**
 * Translate the visible static texts of an HTML fragment: text between tags, placeholder/title/aria-label
 * attributes and confirm('...') messages. Used for the budget module, which prints English strings.
 */
function translateHtmlTexts(string $html): string
{
    if (currentLocale() === 'en') {
        return $html;
    }
    $dictionary = translations(currentLocale());
    $html = preg_replace_callback('/>([^<>]+)</u', static function (array $m) use ($dictionary): string {
        $text = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
        if ($text === '' || !isset($dictionary[$text])) {
            return $m[0];
        }
        return '>' . str_replace(trim($m[1]), e($dictionary[$text]), $m[1]) . '<';
    }, $html) ?? $html;
    $html = preg_replace_callback('/\b(placeholder|title|aria-label)="([^"]*)"/u', static function (array $m) use ($dictionary): string {
        $text = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
        return isset($dictionary[$text]) ? $m[1] . '="' . e($dictionary[$text]) . '"' : $m[0];
    }, $html) ?? $html;
    return preg_replace_callback("/confirm\\('([^']*)'\\)/u", static function (array $m) use ($dictionary): string {
        return isset($dictionary[$m[1]]) ? 'confirm(' . e(json_encode($dictionary[$m[1]], JSON_UNESCAPED_UNICODE)) . ')' : $m[0];
    }, $html) ?? $html;
}

function isHttps(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

// ------------------------------------------------------------------ dates in the active language

function weekdayShort(int $isoWeekday, ?string $locale = null): string
{
    $locale ??= currentLocale();
    $names = $locale === 'lt'
        ? [1 => 'Pr', 'An', 'Tr', 'Kt', 'Pn', 'Št', 'Sk']
        : [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    return $names[$isoWeekday] ?? '';
}

function monthShort(int $month, ?string $locale = null): string
{
    $locale ??= currentLocale();
    $names = $locale === 'lt'
        ? [1 => 'saus.', 'vas.', 'kov.', 'bal.', 'geg.', 'birž.', 'liep.', 'rugp.', 'rugs.', 'spal.', 'lapkr.', 'gruod.']
        : [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    return $names[$month] ?? '';
}

function monthName(int $month, ?string $locale = null): string
{
    $locale ??= currentLocale();
    $names = $locale === 'lt'
        ? [1 => 'Sausis', 'Vasaris', 'Kovas', 'Balandis', 'Gegužė', 'Birželis', 'Liepa', 'Rugpjūtis', 'Rugsėjis', 'Spalis', 'Lapkritis', 'Gruodis']
        : [1 => 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    return $names[$month] ?? '';
}

/** "Dec 14" / "gruod. 14" */
function formatDay(string $date): string
{
    $d = new DateTimeImmutable($date);
    return monthShort((int)$d->format('n')) . ' ' . $d->format('j');
}

/** "Mon, Dec 14, 2026" / "Pr, 2026 gruod. 14" */
function formatLongDate(string $date): string
{
    $d = new DateTimeImmutable($date);
    $weekday = weekdayShort((int)$d->format('N'));
    return currentLocale() === 'lt'
        ? $weekday . ', ' . $d->format('Y') . ' ' . monthShort((int)$d->format('n')) . ' ' . $d->format('j')
        : $weekday . ', ' . monthShort((int)$d->format('n')) . ' ' . $d->format('j') . ', ' . $d->format('Y');
}

/** "December 2026" / "2026 Gruodis" */
function formatMonth(string $month): string
{
    [$year, $m] = array_map('intval', explode('-', $month));
    return currentLocale() === 'lt' ? $year . ' ' . monthName($m) : monthName($m) . ' ' . $year;
}

function statusLabel(?string $status): string
{
    if ($status === null) {
        return '';
    }
    return t(appSettings()['status']['labels'][$status] ?? $status);
}
