<?php
/**
 * Avvio dell'applicazione: configurazione, sessione, periodo di lavoro,
 * richiamo delle azioni (SQL in app/azioni/), funzioni di utilita'.
 */

declare(strict_types=1);

define('APP', __DIR__);
define('VERSIONE', '3.1.0');

require APP . '/comune.php';

date_default_timezone_set('Europe/Rome');
mb_internal_encoding('UTF-8');

$GLOBALS['CONFIG'] = carica_config();
ini_set('display_errors', !empty($GLOBALS['CONFIG']['debug']) ? '1' : '0');
avvia_sessione($GLOBALS['CONFIG']);

// ---------------------------------------------------------------------------
// Sessione
// ---------------------------------------------------------------------------

/** Cartella del sito vista dal browser (es. "/" o "/parrocchia/"). */
function percorso_base(): string
{
    $d = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
    return rtrim($d, '/') . '/';
}

function connessione_sicura(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

function avvia_sessione(array $config)
{
    $durata = (int)($config['durata_sessione'] ?? 8 * 3600);
    $cartella = (string)($config['cartella_sessioni'] ?? '');
    if ($cartella !== '') {
        if (!is_dir($cartella)) {
            @mkdir($cartella, 0700, true);
        }
        if (is_dir($cartella) && is_writable($cartella)) {
            session_save_path($cartella);
        }
    }
    ini_set('session.gc_maxlifetime', (string)$durata);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    session_name('P3WEB');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => percorso_base(),
        'secure' => connessione_sicura(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    // Scadenza "scorrevole": ogni richiesta la sposta in avanti.
    if (!empty($_SESSION['utente_id'])) {
        if ((int)($_SESSION['scadenza'] ?? 0) < time()) {
            $_SESSION = ['scaduta' => 1];
            session_regenerate_id(true);
        } else {
            $_SESSION['scadenza'] = time() + $durata;
        }
    }
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
}

/** Utente collegato e con un esercizio pronto all'uso. */
function collegato(): bool
{
    return !empty($_SESSION['utente_id']) && !empty($_SESSION['pronto']);
}

/** Solo l'utente con ID = 1 e' amministratore (come nell'app desktop). */
function amministratore(): bool
{
    return (int)($_SESSION['utente_id'] ?? 0) === 1;
}

function esci(string $messaggio = '')
{
    $periodo = [anno_corrente(), mese_corrente()];
    $_SESSION = [];
    session_regenerate_id(true);
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
    if ($messaggio !== '') {
        flash($messaggio, true);
    }
    // Anno e mese restano nel cookie per il prossimo accesso.
    salva_periodo_cookie($periodo[0], $periodo[1]);
    vai('./');
}

// ---------------------------------------------------------------------------
// Database / azioni
// ---------------------------------------------------------------------------

function ctx(): Contesto
{
    static $ctx = null;
    if ($ctx === null) {
        $ctx = new Contesto($GLOBALS['CONFIG'], anno_corrente());
    }
    return $ctx;
}

/**
 * Esegue un'azione di app/azioni/ (es. "movimenti.elenco"): stesse funzioni,
 * stesso SQL e stessi controlli dei permessi dell'API della versione Flutter.
 *
 * @return mixed
 */
function azione(string $nome, array $parametri = [])
{
    static $azioni = null;
    if ($azioni === null) {
        $azioni = array_merge(
            require APP . '/azioni/auth.php',
            require APP . '/azioni/anagrafiche.php',
            require APP . '/azioni/esercizio.php',
            require APP . '/azioni/contabilita.php',
            require APP . '/azioni/riepiloghi.php'
        );
    }
    if (!isset($azioni[$nome])) {
        throw new ApiErrore("Azione sconosciuta: $nome", 500);
    }
    return $azioni[$nome](ctx(), new Parametri($parametri));
}

/** Testo da mostrare all'utente per un errore. */
function messaggio_errore(Throwable $e): string
{
    if ($e instanceof ApiErrore) {
        return $e->getMessage();
    }
    if ($e instanceof PDOException) {
        // I messaggi del database (vincoli, chiavi duplicate...) servono
        // all'utente per capire perche' l'operazione non e' riuscita.
        return 'Errore del database: ' . $e->getMessage();
    }
    error_log('Parrocchia3web: ' . $e);
    return 'Errore interno del server.';
}

/** Sessione sparita durante il lavoro: si torna al login. */
function controlla_sessione_scaduta(Throwable $e)
{
    if ($e instanceof ApiErrore && $e->codice === 401) {
        esci($e->getMessage());
    }
}

/**
 * Gestione standard di un POST: verifica CSRF, esegue il gestore indicato
 * dal campo "azione", mette il risultato fra i messaggi e torna alla stessa
 * pagina (Post/Redirect/Get: F5 non ripete l'operazione).
 *
 * Il gestore restituisce il messaggio da mostrare, oppure
 * ['messaggio' => ..., 'vai' => indirizzo] per tornare altrove.
 *
 * @param array<string, callable> $gestori azione => function()
 */
function gestisci_post(array $gestori)
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }
    $destinazione = $_SERVER['REQUEST_URI'] ?? './';
    try {
        verifica_csrf();
        $azione = (string)($_POST['azione'] ?? '');
        if (!isset($gestori[$azione])) {
            throw new ApiErrore('Operazione sconosciuta.');
        }
        $esito = $gestori[$azione]();
        if (is_array($esito)) {
            $destinazione = $esito['vai'] ?? $destinazione;
            $esito = $esito['messaggio'] ?? null;
        }
        if (is_string($esito) && $esito !== '') {
            flash($esito);
        }
    } catch (Throwable $e) {
        controlla_sessione_scaduta($e);
        flash(messaggio_errore($e), true);
    }
    vai($destinazione);
}

/** Testo obbligatorio dal POST (spazi tolti). */
function post_obbligatorio(string $k, string $messaggio): string
{
    $v = trim((string)($_POST[$k] ?? ''));
    if ($v === '') {
        throw new ApiErrore($messaggio);
    }
    return $v;
}

/** Testo facoltativo dal POST; vuoto -> $predefinito. */
function post_testo(string $k, string $predefinito = ''): string
{
    $v = trim((string)($_POST[$k] ?? ''));
    return $v === '' ? $predefinito : $v;
}

// ---------------------------------------------------------------------------
// Periodo di lavoro (tendine Esercizio / Periodo della barra laterale)
// ---------------------------------------------------------------------------

const NOMI_MESI = [
    1 => 'Gennaio', 'Febbraio', 'Marzo', 'Aprile', 'Maggio', 'Giugno',
    'Luglio', 'Agosto', 'Settembre', 'Ottobre', 'Novembre', 'Dicembre',
];

/** 1..12 -> nome del mese; 0 -> "Anno intero". */
function nome_mese(int $m): string
{
    return NOMI_MESI[$m] ?? 'Anno intero';
}

function anno_corrente(): int
{
    return (int)($_SESSION['anno'] ?? periodo_salvato()[0]);
}

/** 0 = anno intero, 1..12 = singolo mese. */
function mese_corrente(): int
{
    return (int)($_SESSION['mese'] ?? 0);
}

/** Primo giorno del periodo (yyyy-mm-dd). */
function data_inizio(): string
{
    $m = mese_corrente();
    return sprintf('%04d-%02d-01', anno_corrente(), $m === 0 ? 1 : $m);
}

/** Ultimo giorno del periodo (yyyy-mm-dd). */
function data_fine(): string
{
    $a = anno_corrente();
    $m = mese_corrente();
    if ($m === 0) {
        return sprintf('%04d-12-31', $a);
    }
    return date('Y-m-t', mktime(0, 0, 0, $m, 1, $a));
}

function imposta_periodo(int $anno, int $mese)
{
    if ($mese < 0 || $mese > 12) {
        $mese = 0;
    }
    $_SESSION['anno'] = $anno;
    $_SESSION['mese'] = $mese;
    salva_periodo_cookie($anno, $mese);
}

/** Ultimo anno/mese usati: al prossimo accesso si riparte da li'. */
function salva_periodo_cookie(int $anno, int $mese)
{
    setcookie('p3_periodo', "$anno.$mese", [
        'expires' => time() + 400 * 86400,
        'path' => percorso_base(),
        'secure' => connessione_sicura(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** @return array{0:int,1:int} anno e mese dell'ultimo utilizzo */
function periodo_salvato(): array
{
    $c = (string)($_COOKIE['p3_periodo'] ?? '');
    if (preg_match('/^(\d{4})\.(\d{1,2})$/', $c, $m)) {
        $mese = (int)$m[2];
        return [(int)$m[1], $mese <= 12 ? $mese : 0];
    }
    return [(int)date('Y'), 0];
}

/** Prefisso delle tabelle dell'esercizio corrente (es. bv2026). */
function prefisso(): string
{
    return ($_SESSION['prefisso'] ?? '') . anno_corrente();
}

// ---------------------------------------------------------------------------
// Parametri dalla richiesta
// ---------------------------------------------------------------------------

/**
 * Data da $_GET: assente -> $predefinita; presente ma vuota -> null
 * (campo azzerato dall'utente); altrimenti yyyy-mm-dd validata.
 */
function data_get(string $k, $predefinita)
{
    if (!array_key_exists($k, $_GET)) {
        return $predefinita;
    }
    return valida_data((string)$_GET[$k]);
}

/** yyyy-mm-dd valida oppure null. */
function valida_data(string $v)
{
    $v = trim($v);
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)
        && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return $v;
    }
    return null;
}

/** Indirizzo di una pagina dell'app con i suoi parametri (null = omesso). */
function url(string $pagina, array $parametri = []): string
{
    $q = ['p' => $pagina];
    foreach ($parametri as $k => $v) {
        if ($v !== null) {
            $q[$k] = $v;
        }
    }
    return '?' . http_build_query($q);
}

/** Stessa pagina con alcuni parametri cambiati (null = tolto). */
function url_con(array $modifiche): string
{
    $q = $_GET;
    foreach ($modifiche as $k => $v) {
        if ($v === null) {
            unset($q[$k]);
        } else {
            $q[$k] = $v;
        }
    }
    return '?' . http_build_query($q);
}

function vai(string $indirizzo)
{
    header('Location: ' . $indirizzo, true, 303);
    exit;
}

// ---------------------------------------------------------------------------
// Sicurezza
// ---------------------------------------------------------------------------

function csrf_campo(): string
{
    return '<input type="hidden" name="_csrf" value="' . h($_SESSION['csrf'] ?? '') . '">';
}

function verifica_csrf()
{
    if (!hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['_csrf'] ?? ''))) {
        throw new ApiErrore('Richiesta scaduta: ricaricare la pagina e riprovare.');
    }
}

// ---------------------------------------------------------------------------
// Messaggi (mostrati come snackbar alla pagina successiva)
// ---------------------------------------------------------------------------

function flash(string $testo, bool $errore = false)
{
    $_SESSION['flash'][] = ['testo' => $testo, 'errore' => $errore];
}

function flash_prendi(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

// ---------------------------------------------------------------------------
// Formattazione all'italiana
// ---------------------------------------------------------------------------

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Valore da mettere in un attributo HTML come JSON. */
function attr_json($v): string
{
    return h(json_encode(
        $v,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)
    ));
}

/** JSON da inserire in un tag <script type="application/json">. */
function json_script($v): string
{
    return json_encode(
        $v,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
            | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)
    );
}

/** 1234.5 -> "1.234,50" */
function fmt_importo($v): string
{
    $v = round((float)$v, 2);
    if (abs($v) < 0.005) {
        $v = 0.0;
    }
    return number_format($v, 2, ',', '.');
}

/** yyyy-mm-dd (anche con orario) -> dd/mm/yyyy */
function fmt_data($d): string
{
    if ($d === null || $d === '') {
        return '';
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string)$d, $m)) {
        return "$m[3]/$m[2]/$m[1]";
    }
    return (string)$d;
}

function oggi(): string
{
    return date('d/m/Y');
}

/** Normalizza un importo scritto all'italiana ("1.234,50") o col punto. */
function normalizza_importo(string $s): string
{
    $t = str_replace([' ', "\xc2\xa0", '€'], '', trim($s));
    if (strpos($t, ',') !== false) {
        $t = str_replace(['.', ','], ['', '.'], $t);
    }
    return $t;
}

function importo_valido(string $s): bool
{
    $t = normalizza_importo($s);
    return $t !== '' && is_numeric($t);
}

/** "1.234,50" oppure "1234.50" -> 1234.5 (0 se non e' un numero). */
function parse_importo(string $s): float
{
    $t = normalizza_importo($s);
    return is_numeric($t) ? (float)$t : 0.0;
}

/** Importo facoltativo (campi filtro): null se vuoto o non valido. */
function importo_opzionale($s)
{
    $s = trim((string)$s);
    return ($s !== '' && importo_valido($s)) ? parse_importo($s) : null;
}

function minuscolo(string $s): string
{
    return mb_strtolower($s, 'UTF-8');
}
