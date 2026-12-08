<?php
/**
 * Classi e funzioni di base: configurazione, accesso al database, sessione,
 * validazione dei parametri, password.
 *
 * Deriva da api/lib/comune.php della versione Flutter: le "azioni" in
 * app/azioni/ (tutto l'SQL del programma) sono le stesse e girano invariate.
 * Cambia solo la sessione: non piu' un token nell'intestazione Authorization
 * ma la normale sessione PHP con cookie, perche' adesso le pagine le genera
 * il server.
 *
 * Compatibile con PHP 7.4 e successivi (anche 8.x).
 */

declare(strict_types=1);

/** Errore da mostrare all'utente (il codice segue la convenzione HTTP). */
class ApiErrore extends Exception
{
    /** @var int */
    public $codice;

    public function __construct(string $messaggio, int $codice = 400)
    {
        parent::__construct($messaggio);
        $this->codice = $codice;
    }
}

// ---------------------------------------------------------------------------
// Configurazione
// ---------------------------------------------------------------------------

/**
 * Cerca il file di configurazione. Il posto migliore e' FUORI dalla cartella
 * pubblicata (se l'hosting lo permette); altrimenti app/config.php, che e'
 * comunque protetto da app/.htaccess.
 */
function carica_config(): array
{
    $candidati = [
        dirname(__DIR__, 2) . '/parrocchia3web_config.php', // sopra il sito
        __DIR__ . '/config.php',                             // www/app/config.php
    ];
    foreach ($candidati as $file) {
        if (is_file($file)) {
            $c = require $file;
            if (is_array($c)) {
                return $c;
            }
        }
    }
    throw new ApiErrore(
        'Configurazione mancante: copiare app/config.esempio.php in '
        . 'app/config.php e scriverci i dati del database.',
        500
    );
}

// ---------------------------------------------------------------------------
// Parametri
// ---------------------------------------------------------------------------

/** Lettura tipizzata dei parametri passati alle azioni. */
class Parametri
{
    /** @var array */
    private $p;

    public function __construct(array $p)
    {
        $this->p = $p;
    }

    public function ha(string $k): bool
    {
        return array_key_exists($k, $this->p) && $this->p[$k] !== null;
    }

    public function testo(string $k, $predefinito = null)
    {
        if (!$this->ha($k)) {
            return $predefinito;
        }
        $v = $this->p[$k];
        if (is_array($v)) {
            throw new ApiErrore("Parametro $k non valido.");
        }
        return (string)$v;
    }

    public function obbligatorio(string $k): string
    {
        $v = $this->testo($k);
        if ($v === null) {
            throw new ApiErrore("Parametro mancante: $k");
        }
        return $v;
    }

    public function intero(string $k, $predefinito = null)
    {
        if (!$this->ha($k)) {
            return $predefinito;
        }
        $v = $this->p[$k];
        if (is_int($v)) {
            return $v;
        }
        if (is_numeric($v) && (string)(int)$v === trim((string)$v)) {
            return (int)$v;
        }
        throw new ApiErrore("Parametro $k: numero intero atteso.");
    }

    public function numero(string $k, $predefinito = null)
    {
        if (!$this->ha($k)) {
            return $predefinito;
        }
        $v = $this->p[$k];
        if (is_int($v) || is_float($v) || is_numeric($v)) {
            return (float)$v;
        }
        throw new ApiErrore("Parametro $k: numero atteso.");
    }

    public function booleano(string $k, bool $predefinito = false): bool
    {
        return $this->ha($k) ? (bool)$this->p[$k] : $predefinito;
    }

    /** Data in formato yyyy-mm-dd (null se assente). */
    public function data(string $k)
    {
        $v = $this->testo($k);
        if ($v === null || $v === '') {
            return null;
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)
            || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new ApiErrore("Parametro $k: data non valida.");
        }
        return $v;
    }
}

// ---------------------------------------------------------------------------
// Contesto: database, sessione, tabelle dell'esercizio
// ---------------------------------------------------------------------------

class Contesto
{
    /** @var array */
    public $config;
    /** @var PDO|null */
    private $pdo;
    /** @var int|null */
    private $anno;
    /** @var array<string,bool> */
    private $tabelleVerificate = [];
    /** @var array<string,bool> */
    private $colonne = [];

    public function __construct(array $config, $anno)
    {
        $this->config = $config;
        $this->anno = $anno;
    }

    public function db(): PDO
    {
        if ($this->pdo === null) {
            $c = $this->config['db'] ?? [];
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $c['host'] ?? 'localhost',
                (int)($c['porta'] ?? 3306),
                $c['database'] ?? ''
            );
            $this->pdo = new PDO($dsn, $c['utente'] ?? '', $c['password'] ?? '', [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Le query riusano lo stesso segnaposto (es. :c due volte),
                // cosa che solo i prepared statement emulati permettono.
                PDO::ATTR_EMULATE_PREPARES => true,
            ]);
        }
        return $this->pdo;
    }

    // --- query -------------------------------------------------------------

    public function righe(string $sql, array $p = []): array
    {
        $st = $this->db()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    }

    public function riga(string $sql, array $p = [])
    {
        $r = $this->righe($sql, $p);
        return $r ? $r[0] : null;
    }

    /** @return mixed */
    public function scalare(string $sql, array $p = [])
    {
        $st = $this->db()->prepare($sql);
        $st->execute($p);
        $v = $st->fetchColumn();
        return $v === false ? null : $v;
    }

    public function esegui(string $sql, array $p = []): int
    {
        $st = $this->db()->prepare($sql);
        $st->execute($p);
        return $st->rowCount();
    }

    public function inserisci(string $sql, array $p = []): int
    {
        $this->esegui($sql, $p);
        return (int)$this->db()->lastInsertId();
    }

    // --- sessione (cookie PHP, aperta da avvia_sessione in core.php) --------

    /** Registra l'utente appena autenticato nella sessione corrente. */
    public function nuovaSessione(array $dati): string
    {
        // Nuovo identificativo a ogni accesso: un id "regalato" prima del
        // login non resta valido dopo.
        session_regenerate_id(true);
        $_SESSION = $dati;
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
        return session_id();
    }

    /** Dati della sessione corrente; errore 401 se nessuno e' collegato. */
    public function sessione(): array
    {
        if (empty($_SESSION['utente_id'])) {
            throw new ApiErrore('Sessione scaduta: accedere di nuovo.', 401);
        }
        return $_SESSION;
    }

    public function chiudiSessione()
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public function utenteId(): int
    {
        return (int)$this->sessione()['utente_id'];
    }

    /**
     * Ruolo dell'utente collegato: 'admin', 'utente' o 'lettura'. Senza la
     * colonna utenti.RUOLO (database non ancora aggiornato) vale la regola
     * dell'app desktop: amministratore e' solo l'utente con ID 1.
     */
    public function ruolo(): string
    {
        $s = $this->sessione();
        if (!empty($s['ruolo'])) {
            return (string)$s['ruolo'];
        }
        return (int)$s['utente_id'] === 1 ? 'admin' : 'utente';
    }

    public function amministratore(): bool
    {
        return $this->ruolo() === 'admin';
    }

    public function richiediAmministratore()
    {
        if (!$this->amministratore()) {
            throw new ApiErrore("Operazione riservata all'amministratore.", 403);
        }
    }

    /** PREFISSO della societa' dell'utente (es. "bv"). */
    public function prefissoSocieta(): string
    {
        return (string)$this->sessione()['prefisso'];
    }

    // --- tabelle dell'esercizio ------------------------------------------------

    public function anno(): int
    {
        if ($this->anno === null || $this->anno < 1900 || $this->anno > 2999) {
            throw new ApiErrore('Esercizio (anno) non indicato.');
        }
        return $this->anno;
    }

    /** Prefisso delle tabelle dell'esercizio: societa' + anno (es. bv2026). */
    public function prefisso($anno = null): string
    {
        $p = $this->prefissoSocieta() . ($anno ?? $this->anno());
        return valida_prefisso($p);
    }

    /**
     * Nome di tabella dell'esercizio corrente, gia' quotato: es.
     * tabella('conti') -> `bv2026conti`. Verifica che la tabella esista,
     * cosi' un anno sbagliato da' un messaggio chiaro invece di un errore SQL.
     */
    public function tabella(string $nome, $anno = null): string
    {
        $t = $this->prefisso($anno) . $nome;
        if (!isset($this->tabelleVerificate[$t])) {
            if (!$this->tabellaEsiste($t)) {
                throw new ApiErrore("L'esercizio non esiste: tabella $t mancante.", 404);
            }
            $this->tabelleVerificate[$t] = true;
        }
        return "`$t`";
    }

    public function colonnaEsiste(string $tabella, string $colonna): bool
    {
        $k = "$tabella.$colonna";
        if (!isset($this->colonne[$k])) {
            $this->colonne[$k] = (int)$this->scalare(
                'SELECT COUNT(*) FROM information_schema.COLUMNS '
                . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c',
                ['t' => $tabella, 'c' => $colonna]
            ) > 0;
        }
        return $this->colonne[$k];
    }

    public function tabellaEsiste(string $nome): bool
    {
        return (int)$this->scalare(
            'SELECT COUNT(*) FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t',
            ['t' => $nome]
        ) > 0;
    }
}

function valida_prefisso(string $p): string
{
    if (!preg_match('/^[A-Za-z0-9_]{1,40}$/', $p)) {
        throw new ApiErrore("Prefisso non valido: \"$p\"");
    }
    return $p;
}

/** Condizioni sul periodo (m.DATA) e relativi parametri. */
function condizioni_periodo(Parametri $par, array &$p): array
{
    $cond = [];
    $dal = $par->data('dal');
    $al = $par->data('al');
    if ($dal !== null) {
        $cond[] = 'm.DATA >= :dal';
        $p['dal'] = $dal;
    }
    if ($al !== null) {
        $cond[] = 'm.DATA <= :al';
        $p['al'] = $al;
    }
    return $cond;
}

// ---------------------------------------------------------------------------
// Password. Due formati:
//   - quello dell'app desktop (core/password.dart), usato per default:
//         sha256$<salt esadecimale>$<hash esadecimale>
//     hash = SHA-256(salt in byte + password in UTF-8);
//   - quello moderno di PHP (password_hash, bcrypt/argon2), molto piu'
//     resistente ai tentativi a raffica se il database venisse rubato. Si
//     attiva con 'password_moderne' => true in config.php SOLO quando l'app
//     desktop non usa piu' questo database: lei non saprebbe leggerlo.
// Le password ancora in chiaro sono accettate e convertite al primo accesso
// (o tutte insieme dalla pagina Utenti).
// ---------------------------------------------------------------------------

/** Lunghezza minima delle nuove password. */
const PASSWORD_MIN = 8;

function password_moderne(): bool
{
    return !empty($GLOBALS['CONFIG']['password_moderne']);
}

function password_e_moderna(string $memorizzata): bool
{
    $info = password_get_info($memorizzata);
    return !empty($info['algo']);
}

function password_e_sha256(string $memorizzata): bool
{
    return strpos($memorizzata, 'sha256$') === 0
        && count(explode('$', $memorizzata)) === 3;
}

function password_e_cifrata(string $memorizzata): bool
{
    return password_e_sha256($memorizzata) || password_e_moderna($memorizzata);
}

function password_cifra(string $password): string
{
    if (password_moderne()) {
        return password_hash($password, PASSWORD_DEFAULT);
    }
    $salt = random_bytes(16);
    return 'sha256$' . bin2hex($salt) . '$' . hash('sha256', $salt . $password);
}

/** La password memorizzata va riscritta nel formato in uso? */
function password_da_aggiornare(string $memorizzata): bool
{
    if (!password_e_cifrata($memorizzata)) {
        return true;
    }
    if (password_moderne()) {
        return !password_e_moderna($memorizzata) || password_needs_rehash($memorizzata, PASSWORD_DEFAULT);
    }
    return false;
}

function password_verifica(string $password, string $memorizzata): bool
{
    if (password_e_moderna($memorizzata)) {
        return password_verify($password, $memorizzata);
    }
    if (!password_e_sha256($memorizzata)) {
        return hash_equals($memorizzata, $password);
    }
    list(, $saltHex, $hash) = explode('$', $memorizzata);
    if ($saltHex === '' || strlen($saltHex) % 2 !== 0 || !ctype_xdigit($saltHex)) {
        return false;
    }
    $calcolato = hash('sha256', hex2bin($saltHex) . $password);
    return hash_equals(strtolower($hash), $calcolato);
}

// ---------------------------------------------------------------------------
// Limite ai tentativi di accesso: dopo TENTATIVI_MAX password sbagliate in
// TENTATIVI_FINESTRA secondi per lo stesso nome utente (o TENTATIVI_MAX_IP
// dallo stesso indirizzo, piu' alto perche' in parrocchia piu' persone
// escono su Internet con lo stesso indirizzo), l'accesso resta bloccato fino
// allo scadere della finestra. I
// conteggi stanno in un file di app/sessioni (non raggiungibile dal browser),
// cosi' non serve nessuna tabella nel database.
// ---------------------------------------------------------------------------

const TENTATIVI_MAX = 5;
const TENTATIVI_MAX_IP = 20;
const TENTATIVI_FINESTRA = 15 * 60;

function tentativi_file(): string
{
    return dirname(__DIR__) . '/app/sessioni/tentativi_accesso.json';
}

/** @return string[] chiavi (nome utente, indirizzo) da contare */
function tentativi_chiavi(string $nome): array
{
    return [
        'u:' . hash('sha256', mb_strtolower(trim($nome), 'UTF-8')),
        'ip:' . hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? '')),
    ];
}

/**
 * Apre il file dei tentativi, passa i dati (gia' ripuliti dai vecchi) a $f e
 * salva quello che $f restituisce. Se il file non e' utilizzabile il limite
 * non si applica (meglio che bloccare tutti gli accessi).
 */
function tentativi_aggiorna(callable $f)
{
    $file = tentativi_file();
    $h = @fopen($file, 'c+');
    if ($h === false) {
        error_log('Parrocchia3web: impossibile usare ' . $file);
        $f([]);
        return;
    }
    try {
        flock($h, LOCK_EX);
        $dati = json_decode((string)stream_get_contents($h), true);
        $dati = is_array($dati) ? $dati : [];
        $limite = time() - TENTATIVI_FINESTRA;
        foreach ($dati as $k => $ore) {
            $dati[$k] = array_values(array_filter((array)$ore, function ($t) use ($limite) {
                return (int)$t > $limite;
            }));
            if (!$dati[$k]) {
                unset($dati[$k]);
            }
        }
        $nuovi = $f($dati);
        ftruncate($h, 0);
        rewind($h);
        fwrite($h, json_encode($nuovi));
        fflush($h);
    } finally {
        flock($h, LOCK_UN);
        fclose($h);
    }
}

/** Minuti di attesa se l'accesso e' bloccato, altrimenti 0. */
function tentativi_attesa(string $nome): int
{
    $attesa = 0;
    tentativi_aggiorna(function (array $dati) use ($nome, &$attesa) {
        foreach (tentativi_chiavi($nome) as $k) {
            $ore = $dati[$k] ?? [];
            $max = strpos($k, 'ip:') === 0 ? TENTATIVI_MAX_IP : TENTATIVI_MAX;
            if (count($ore) >= $max) {
                $sblocco = min($ore) + TENTATIVI_FINESTRA;
                $attesa = max($attesa, (int)ceil(($sblocco - time()) / 60));
            }
        }
        return $dati;
    });
    return $attesa;
}

function tentativi_fallito(string $nome)
{
    tentativi_aggiorna(function (array $dati) use ($nome) {
        foreach (tentativi_chiavi($nome) as $k) {
            $dati[$k][] = time();
        }
        return $dati;
    });
}

/** Accesso riuscito: si azzera il conteggio del nome utente. */
function tentativi_azzera(string $nome)
{
    tentativi_aggiorna(function (array $dati) use ($nome) {
        unset($dati[tentativi_chiavi($nome)[0]]);
        return $dati;
    });
}
