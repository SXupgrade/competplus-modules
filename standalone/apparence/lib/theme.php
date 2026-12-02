<?php
/**
 * Apparence — Ianseo's colours, from a handful of tokens.
 *
 * Ianseo draws almost everything with the CSS variables of Common/Styles/colors.css (--header-dark,
 * --table-background, --text-white…), and a few colours written in Blue_screen.css / Menu.css
 * (menu, disabled fields, alerts). A theme redefines those variables and overrides the written
 * colours, in one <style> block that menu.php prints on every page (Ianseo includes every
 * Modules/Custom/<id>/menu.php while it prints its menu bar).
 *
 * Settings: ModulesParameters "Apparence" / "theme", competition 0 = the installation's choice;
 * a cookie "ianseo_apparence" = this computer's choice, which wins.
 * A choice: {"preset": "dark"} or {"preset": "custom", "colors": {bg, surface, text, primary, onPrimary, header}}.
 */

const APP_MODULE = 'Apparence';
const APP_COOKIE = 'ianseo_apparence';
const APP_TOKENS = ['bg', 'surface', 'text', 'primary', 'onPrimary', 'header'];

/** name, description, tokens, dark (darker status colours, dark native widgets). 'classic' = Ianseo as shipped. */
function app_presets(): array
{
    return [
        'classic' => ['name' => 'Ianseo classique', 'desc' => 'Les couleurs d’origine.', 'dark' => false,
            'colors' => ['bg' => '#f0f8ff', 'surface' => '#f9fcff', 'text' => '#000000', 'primary' => '#004488', 'onPrimary' => '#f2f9ff', 'header' => '#bfddff']],
        'dark' => ['name' => 'Sombre', 'desc' => 'Fond anthracite, repos des yeux en salle sombre.', 'dark' => true,
            'colors' => ['bg' => '#14181f', 'surface' => '#1d232c', 'text' => '#e4e8ee', 'primary' => '#7cb3ff', 'onPrimary' => '#0d1420', 'header' => '#2a3442']],
        'ocean' => ['name' => 'Océan', 'desc' => 'Bleu-vert apaisant.', 'dark' => false,
            'colors' => ['bg' => '#eef7f8', 'surface' => '#fbfefe', 'text' => '#10302f', 'primary' => '#0f6e73', 'onPrimary' => '#effcfc', 'header' => '#bfe3e4']],
        'forest' => ['name' => 'Forêt', 'desc' => 'Vert des parcours nature.', 'dark' => false,
            'colors' => ['bg' => '#f1f6ee', 'surface' => '#fcfdfa', 'text' => '#1c2a17', 'primary' => '#2f6b2a', 'onPrimary' => '#f3fbef', 'header' => '#cfe5c4']],
        'terracotta' => ['name' => 'Terracotta', 'desc' => 'Tons chauds, sable et brique.', 'dark' => false,
            'colors' => ['bg' => '#faf4ee', 'surface' => '#fffcf8', 'text' => '#3a2418', 'primary' => '#a4462a', 'onPrimary' => '#fff6f1', 'header' => '#f0d4c2']],
        'lavender' => ['name' => 'Lavande', 'desc' => 'Violet doux.', 'dark' => false,
            'colors' => ['bg' => '#f5f3fb', 'surface' => '#fdfcff', 'text' => '#241d38', 'primary' => '#5b3fa8', 'onPrimary' => '#f7f3ff', 'header' => '#ddd3f5']],
        'midnight' => ['name' => 'Nuit', 'desc' => 'Sombre bleu nuit, accents dorés.', 'dark' => true,
            'colors' => ['bg' => '#0f1626', 'surface' => '#172238', 'text' => '#e6e9f2', 'primary' => '#f2c14e', 'onPrimary' => '#1a1405', 'header' => '#24324f']],
    ];
}

function app_is_hex(string $c): bool
{
    return (bool)preg_match('/^#[0-9a-fA-F]{6}$/', $c);
}

/** Validates a choice; returns null if unusable. */
function app_clean(?array $choice): ?array
{
    if (!$choice) {
        return null;
    }
    $preset = (string)($choice['preset'] ?? '');
    if ($preset === 'custom') {
        $colors = [];
        foreach (APP_TOKENS as $k) {
            $c = strtolower((string)($choice['colors'][$k] ?? ''));
            if (!app_is_hex($c)) {
                return null;
            }
            $colors[$k] = $c;
        }
        return ['preset' => 'custom', 'colors' => $colors];
    }
    return isset(app_presets()[$preset]) ? ['preset' => $preset] : null;
}

// ── Colour helpers ───────────────────────────────────────────────────────────

function app_rgb(string $hex): array
{
    $hex = ltrim($hex, '#');
    return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
}

function app_hex(array $rgb): string
{
    return sprintf('#%02x%02x%02x', ...array_map(fn($v) => max(0, min(255, (int)round($v))), $rgb));
}

/** $a mixed with $t of $b (0 = $a, 1 = $b). */
function app_mix(string $a, string $b, float $t): string
{
    $x = app_rgb($a);
    $y = app_rgb($b);
    return app_hex([$x[0] + ($y[0] - $x[0]) * $t, $x[1] + ($y[1] - $x[1]) * $t, $x[2] + ($y[2] - $x[2]) * $t]);
}

function app_luminance(string $hex): float
{
    $f = function ($v) {
        $v /= 255;
        return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    };
    [$r, $g, $b] = app_rgb($hex);
    return 0.2126 * $f($r) + 0.7152 * $f($g) + 0.0722 * $f($b);
}

function app_contrast(string $a, string $b): float
{
    $l1 = app_luminance($a);
    $l2 = app_luminance($b);
    return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
}

// ── Theme → CSS ──────────────────────────────────────────────────────────────

/** Tokens and dark flag of a (clean) choice. */
function app_resolve(array $choice): array
{
    if ($choice['preset'] === 'custom') {
        $c = $choice['colors'];
        return [$c, app_luminance($c['bg']) < 0.2];
    }
    $p = app_presets()[$choice['preset']];
    return [$p['colors'], $p['dark']];
}

/** The <style> content for a choice; '' for Ianseo classique (nothing to change). */
function app_css(array $choice): string
{
    if ($choice['preset'] === 'classic') {
        return '';
    }
    [$c, $dark] = app_resolve($choice);
    $bg = $c['bg'];
    $surface = $c['surface'];
    $text = $c['text'];
    $primary = $c['primary'];
    $on = $c['onPrimary'];
    $header = $c['header'];
    $alt = app_mix($surface, $bg, 0.55);
    $line = app_mix($header, $bg, 0.35);
    $muted = app_mix($text, $bg, 0.45);
    $hover = app_mix($primary, $surface, $dark ? 0.75 : 0.82);
    $primaryHover = app_mix($primary, $dark ? '#ffffff' : '#000000', 0.18);
    $inputBorder = app_mix($primary, $surface, 0.55);
    // Status colours: Ianseo's pastel ones on a light theme, deep tints on a dark one (text stays readable).
    $st = $dark
        ? ['green' => '#1f4d2c', 'yellow' => '#3d3820', 'pink' => '#4a2c57', 'lightPink' => '#5a3820', 'orange' => '#6a4a00', 'lightRed' => '#5e2424', 'darkRed' => '#a8322a', 'grey' => app_mix($surface, $text, 0.12), 'darkGrey' => app_mix($surface, $text, 0.3), 'unsaved' => '#3d2733', 'hoverRow' => '#24502c', 'hoverInput' => '#1d3a22']
        : ['green' => app_mix('#a0ffa0', $surface, 0.35), 'yellow' => app_mix('#fff59a', $surface, 0.4), 'pink' => '#e8a0ff', 'lightPink' => '#ffcc99', 'orange' => '#ffd000', 'lightRed' => '#ffa0a0', 'darkRed' => '#e00000', 'grey' => app_mix($surface, $text, 0.08), 'darkGrey' => app_mix($surface, $text, 0.4), 'unsaved' => '#fff0f5', 'hoverRow' => '#9fff7c', 'hoverInput' => '#e1ffde'];
    $vars = [
        '--black' => $text, '--text-white' => $surface, '--main-text' => $primary,
        '--header-light' => $bg, '--header-dark' => $primary, '--border-dark' => $primary,
        '--table-background' => $line, '--row-background' => $surface, '--row-main-text' => $on,
        '--bg-cell-header' => $header, '--input-border' => $inputBorder,
        '--text-primary' => $primary, '--text-primary-hover' => $primaryHover, '--text-muted' => $muted, '--text-secondary' => $muted,
        '--bg-green' => $st['green'], '--bg-yellow' => $st['yellow'], '--bg-pink' => $st['pink'], '--light-pink' => $st['lightPink'],
        '--bg-orange' => $st['orange'], '--light-red' => $st['lightRed'], '--dark-red' => $st['darkRed'],
        '--light-grey' => $st['grey'], '--dark-grey' => $st['darkGrey'],
    ] + app_module_tokens($c, $dark);
    $css = ':root{' . implode('', array_map(fn($k, $v) => "$k:$v;", array_keys($vars), $vars)) . ($dark ? 'color-scheme:dark;' : '') . '}';
    // Colours written in Ianseo's style sheets.
    $css .= "#navigation{background-color:$surface;}"
        . "#navigation ul ul,#navigation ul ul li:hover>ul{background:$surface;border-color:$line;box-shadow:0 3px 6px rgba(0,0,0," . ($dark ? '.5' : '.18') . ");}"
        . "#navigation ul li a{color:$primary;}"
        . "#navigation ul li a:hover,#navigation a.submenu:hover{background-color:$hover;}"
        . "#TourInfo,#TourInfo table.Tabella,#TourInfo table.Tabella tr{background-color:$bg;color:$primary;}"
        . "table.Tabella tr.OtherColor{background-color:$alt;}"
        . ".HeadBlueBg-Dark{color:$on;}"
        . ".LinkRevert{color:$on;}"
        . "input[disabled],select[disabled]{background:" . $st['grey'] . "!important;color:$muted;}"
        . "input.unsaved{background-color:" . $st['unsaved'] . ";}"
        . ".rowHover:hover{background-color:" . $st['hoverRow'] . "!important;}"
        . ".rowHover:hover input,.rowHover:hover select{background-color:" . $st['hoverInput'] . "!important;}"
        . ".modal{background:{$bg}b3;}"
        . ".Button{border-color:$inputBorder;color:$primary;}"
        . "input::placeholder,textarea::placeholder{color:$muted;}";
    if ($dark) {
        $css .= ".alert-warning{background-color:#4f4512;border-color:#8a7a2a;color:$text;}"
            . ".alert-danger{background-color:#5e2424;border-color:#a8322a;color:$text;}"
            . ".alert-success{background-color:#1f4d2c;border-color:#3f8a52;color:$text;}"
            . "#NoAccess{background:#3a1f1f;border-color:#a8322a;color:$text;}"
            . ".WhatIanseoDoes{background-color:rgba(255,255,255,.06);border-color:$line;}"
            . "#TourInfo img{filter:brightness(1.8);}"; // Ianseo's logo is dark blue
    }
    return $css;
}

/**
 * Tokens for the Compet+ modules (Greffe, Result'Anseo, Rapport d'arbitrage, Compet+ Store…): each
 * module's CSS reads them as var(--app-…, its own colour), so it follows the theme when one is
 * active and keeps its own look otherwise (no theme, or "Ianseo classique").
 */
function app_module_tokens(array $c, bool $dark): array
{
    $bg = $c['bg'];
    $surface = $c['surface'];
    $text = $c['text'];
    $primary = $c['primary'];
    return [
        '--app-dark' => $dark ? '1' : '0',
        '--app-bg' => $bg,
        '--app-surface' => $surface,
        '--app-soft' => app_mix($surface, $text, $dark ? 0.08 : 0.05),
        '--app-text' => $text,
        '--app-muted' => app_mix($text, $surface, 0.4),
        '--app-line' => app_mix($surface, $text, $dark ? 0.18 : 0.12),
        '--app-primary' => $primary,
        '--app-primary-2' => app_mix($primary, $surface, 0.35),
        '--app-primary-soft' => app_mix($primary, $surface, $dark ? 0.78 : 0.88),
        '--app-on-primary' => $c['onPrimary'],
        '--app-header' => $c['header'],
        '--app-ok' => $dark ? '#5fd98a' : '#15803d',
        '--app-ok-bg' => $dark ? '#1c3a26' : '#e7f7ee',
        '--app-warn' => $dark ? '#f0c95a' : '#9a6700',
        '--app-warn-bg' => $dark ? '#3a3216' : '#fff6dc',
        '--app-bad' => $dark ? '#ff8a80' : '#b91c1c',
        '--app-bad-bg' => $dark ? '#3e1d1d' : '#fdeaea',
        '--app-shadow' => $dark ? 'rgba(0,0,0,.55)' : 'rgba(15,23,42,.12)',
        // A dark plate for logos drawn for a dark background (Compet+ Store), on a light theme only.
        '--app-plate' => $dark ? 'transparent' : '#161e2e',
        '--app-plate-pad' => $dark ? '0' : '3px 8px',
        '--app-primary-line' => app_mix($primary, $surface, $dark ? 0.55 : 0.7),
        '--app-ok-line' => $dark ? '#2f6b43' : '#9fdcb8',
        '--app-warn-line' => $dark ? '#6b5a22' : '#f1d58a',
        '--app-bad-line' => $dark ? '#7a3030' : '#f3c2c2',
    ];
}

// ── Settings ─────────────────────────────────────────────────────────────────

function app_rows(string $sql): array
{
    $out = [];
    $rs = safe_r_sql($sql);
    while ($rs && ($row = safe_fetch($rs))) {
        $out[] = (array)$row;
    }
    return $out;
}

/** The installation's choice (ModulesParameters, competition 0). */
function app_installation_choice(): array
{
    $raw = app_rows("SELECT MpValue FROM ModulesParameters WHERE MpModule='" . APP_MODULE . "' AND MpParameter='theme' AND MpTournament=0")[0]['MpValue'] ?? '';
    return app_clean(json_decode((string)$raw, true) ?: null) ?? ['preset' => 'classic'];
}

function app_save_installation_choice(array $choice): void
{
    // Written in SQL: Ianseo's own helpers would replace competition 0 by the open competition.
    safe_w_sql("REPLACE INTO ModulesParameters (MpModule, MpParameter, MpTournament, MpValue) VALUES ('" . APP_MODULE . "', 'theme', 0, "
        . StrSafe_DB(json_encode($choice, JSON_UNESCAPED_SLASHES)) . ')');
}

/** This computer's choice (cookie), or null. */
function app_computer_choice(): ?array
{
    if (empty($_COOKIE[APP_COOKIE])) {
        return null;
    }
    return app_clean(json_decode((string)$_COOKIE[APP_COOKIE], true) ?: null);
}

/** What applies here: this computer's choice, else the installation's. */
function app_effective_choice(): array
{
    return app_computer_choice() ?? app_installation_choice();
}
