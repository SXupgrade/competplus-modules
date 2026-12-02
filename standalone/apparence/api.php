<?php
/**
 * Apparence — JSON actions:
 *   state                       presets, choices (installation, this computer), rights
 *   css&p=<choice>              the CSS of a choice, for the live preview, and contrast warnings
 *   save&scope=computer|installation&p=<choice>, reset (this computer back to the installation's)
 * Choices are base64url JSON ({"preset":"dark"} or {"preset":"custom","colors":{…}}).
 * Writes need the session token; the installation's choice needs Ianseo's Root right.
 */
define('APP_DIR', __DIR__);
require_once dirname(__DIR__, 3) . '/config.php'; // Ianseo — top level on purpose
require_once __DIR__ . '/lib/theme.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function app_out(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
$canInstall = (int)checkFullACL(AclRoot, '', AclReadOnly, false) >= AclReadWrite;
$choiceIn = function () {
    $raw = base64_decode(strtr((string)($_GET['p'] ?? ''), '-_', '+/'), true);
    $c = app_clean(is_string($raw) ? (json_decode($raw, true) ?: null) : null);
    if (!$c) {
        app_out(['ok' => false, 'message' => 'Réglage invalide (couleurs au format #rrggbb).'], 400);
    }
    return $c;
};
/** Readability checks of a choice (WCAG contrast ratios). */
function app_warnings(array $choice): array
{
    [$c] = app_resolve($choice);
    $w = [];
    $checks = [
        ['text', 'bg', 4.5, 'Texte sur le fond'], ['text', 'surface', 4.5, 'Texte dans les tableaux'],
        ['onPrimary', 'primary', 4.5, 'Texte des bandeaux de titre'], ['primary', 'surface', 3, 'Liens et titres sur les tableaux'],
        ['primary', 'header', 3, 'Texte des en-têtes de tableau'],
    ];
    foreach ($checks as [$a, $b, $min, $label]) {
        $r = app_contrast($c[$a], $c[$b]);
        if ($r < $min) {
            $w[] = sprintf('%s : contraste %.1f:1, peu lisible (%s:1 conseillé).', $label, $r, $min);
        }
    }
    return $w;
}

$action = (string)($_GET['action'] ?? 'state');
if (in_array($action, ['save', 'reset'], true) && !hash_equals((string)($_SESSION['app_csrf'] ?? ''), (string)($_GET['token'] ?? ''))) {
    app_out(['ok' => false, 'message' => 'Session expirée : rechargez la page.'], 403);
}
try {
    switch ($action) {
        case 'css':
            $c = $choiceIn();
            app_out(['ok' => true, 'css' => app_css($c), 'warnings' => app_warnings($c)]);
        case 'save':
            $c = $choiceIn();
            if (($_GET['scope'] ?? '') === 'installation') {
                if (!$canInstall) {
                    app_out(['ok' => false, 'message' => 'Le réglage de toute l’installation demande le droit Ianseo « Root ».'], 403);
                }
                app_save_installation_choice($c);
            } else {
                $value = json_encode($c, JSON_UNESCAPED_SLASHES);
                setcookie(APP_COOKIE, $value, ['expires' => time() + 400 * 86400, 'path' => $CFG->ROOT_DIR, 'samesite' => 'Lax']);
                $_COOKIE[APP_COOKIE] = $value;
            }
            break;
        case 'reset':
            setcookie(APP_COOKIE, '', ['expires' => time() - 3600, 'path' => $CFG->ROOT_DIR, 'samesite' => 'Lax']);
            unset($_COOKIE[APP_COOKIE]);
            break;
        case 'state':
            break;
        default:
            app_out(['ok' => false, 'message' => 'Action inconnue.'], 400);
    }
    $presets = [];
    foreach (app_presets() as $id => $p) {
        $presets[] = ['id' => $id, 'name' => $p['name'], 'desc' => $p['desc'], 'dark' => $p['dark'], 'colors' => $p['colors']];
    }
    app_out(['ok' => true, 'state' => [
        'presets' => $presets,
        'installation' => app_installation_choice(),
        'computer' => app_computer_choice(),
        'canInstall' => $canInstall,
    ]]);
} catch (Throwable $e) {
    app_out(['ok' => false, 'message' => 'Erreur : ' . $e->getMessage()], 500);
}
