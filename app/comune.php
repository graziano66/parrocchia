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

    /** Solo l'utente con ID 1 e' amministratore (come nell'app desktop). */
    public function amministratore(): bool
    {
        return $this->utenteId() === 1;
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
// Password: stesso formato dell'app desktop (core/password.dart)
//     sha256$<salt esadecimale>$<hash esadecimale>
// hash = SHA-256(salt in byte + password in UTF-8). Le password ancora in
// chiaro sono accettate e convertite al primo accesso.
// ---------------------------------------------------------------------------

function password_e_cifrata(string $memorizzata): bool
{
    return strpos($memorizzata, 'sha256$') === 0
        && count(explode('$', $memorizzata)) === 3;
}

function password_cifra(string $password): string
{
    $salt = random_bytes(16);
    return 'sha256$' . bin2hex($salt) . '$' . hash('sha256', $salt . $password);
}

function password_verifica(string $password, string $memorizzata): bool
{
    if (!password_e_cifrata($memorizzata)) {
        return hash_equals($memorizzata, $password);
    }
    list(, $saltHex, $hash) = explode('$', $memorizzata);
    if ($saltHex === '' || strlen($saltHex) % 2 !== 0 || !ctype_xdigit($saltHex)) {
        return false;
    }
    $calcolato = hash('sha256', hex2bin($saltHex) . $password);
    return hash_equals(strtolower($hash), $calcolato);
}
