<?php
/**
 * Gestione Parrocchia - versione web PHP + BeerCSS.
 *
 * Unico punto di ingresso: ?p=<pagina>. Le pagine stanno in app/pagine/,
 * l'SQL in app/azioni/ (stesse azioni dell'API della versione Flutter).
 */

declare(strict_types=1);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');

try {
    require __DIR__ . '/app/core.php';
} catch (Throwable $e) {
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    $msg = $e instanceof ApiErrore ? $e->getMessage() : 'Errore di avvio del programma.';
    echo '<!doctype html><meta charset="utf-8"><title>Gestione Parrocchia</title>',
        '<p style="font-family:sans-serif;padding:2rem">',
        htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'), '</p>';
    exit;
}
require APP . '/ui.php';
require APP . '/report.php';
azioni_registrate();

$pagina = (string)($_GET['p'] ?? '');

if ($pagina === 'esci') {
    esci();
}

if (!collegato()) {
    require APP . '/pagine/login.php';
    exit;
}

// Cambio di societa'/esercizio/periodo dalle tendine della barra laterale: le
// pagine ripartono dal nuovo periodo (come la KeyedSubtree della versione Flutter).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['_periodo'])) {
    $p = (string)($_POST['pagina'] ?? 'movimenti');
    try {
        verifica_csrf();
        $anno = (int)($_POST['anno'] ?? anno_corrente());
        $mese = (int)($_POST['mese'] ?? 0);
        $idSocieta = (int)($_POST['societa'] ?? 0);
        if ($idSocieta > 0 && $idSocieta !== (int)($_SESSION['societa_id'] ?? 0)) {
            $s = azione('societa.seleziona', ['id' => $idSocieta]);
            // L'anno scelto potrebbe non esistere per la nuova societa':
            // si passa al suo esercizio piu' recente.
            $anni = array_map('intval', azione('esercizio.anni'));
            if (!$anni) {
                flash("La societa' \"" . $s['DESCRIZIONE'] . "\" non ha ancora esercizi: crearne uno da qui.");
                $p = 'impostazioni';
            } elseif (!in_array($anno, $anni, true)) {
                $anno = max($anni);
            }
        }
        imposta_periodo($anno, $mese);
    } catch (Throwable $e) {
        controlla_sessione_scaduta($e);
        flash(messaggio_errore($e), true);
    }
    vai(url($p, array_intersect_key($_GET, ['tipo' => 1, 'scheda' => 1])));
}

$ammesse = array_column(voci_menu(), 'p');
if (!in_array($pagina, $ammesse, true)) {
    $pagina = 'movimenti';
}

try {
    require APP . "/pagine/$pagina.php";
} catch (Throwable $e) {
    controlla_sessione_scaduta($e);
    if (!headers_sent()) {
        pagina_inizio('Errore', $pagina);
    }
    echo '<div class="pagina-testo">', avviso_errore(messaggio_errore($e)), '</div>';
    pagina_fine();
}
