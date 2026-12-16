<?php
/**
 * Funzioni di sistema: aggiornamento del database, esercizi chiusi, registro
 * delle modifiche, backup.
 *
 * Le tabelle nuove (registro, esercizi_chiusi, movimenti_rapidi se manca) e la colonna utenti.RUOLO si
 * creano dalla pagina Impostazioni ("Aggiorna database") oppure con lo
 * script app/sql/2026-12-08_ruoli_registro_chiusure.sql. Finche' mancano il
 * programma funziona come prima: niente registro, niente esercizi chiusi,
 * amministratore solo l'utente con ID 1.
 */

declare(strict_types=1);

const RUOLI = ['admin' => 'Amministratore', 'utente' => 'Utente', 'lettura' => 'Sola lettura'];

// ---------------------------------------------------------------------------
// Aggiornamento del database
// ---------------------------------------------------------------------------

/**
 * Modifiche al database ancora da fare: descrizione => istruzioni SQL.
 *
 * @return array<string, string[]>
 */
function aggiornamenti_mancanti(Contesto $ctx): array
{
    $mancanti = [];
    if (!$ctx->colonnaEsiste('utenti', 'RUOLO')) {
        $mancanti['Colonna utenti.RUOLO (amministratore, utente, sola lettura)'] = [
            "ALTER TABLE utenti ADD COLUMN RUOLO varchar(20) NOT NULL DEFAULT 'utente'",
            "UPDATE utenti SET RUOLO = 'admin' WHERE ID = 1",
        ];
    }
    if (!$ctx->tabellaEsiste('esercizi_chiusi')) {
        $mancanti['Tabella esercizi_chiusi (blocco degli esercizi chiusi)'] = [SQL_ESERCIZI_CHIUSI];
    }
    if (!$ctx->tabellaEsiste('registro')) {
        $mancanti['Tabella registro (chi ha modificato cosa e quando)'] = [SQL_REGISTRO];
    }
    if (!$ctx->tabellaEsiste('movimenti_rapidi')) {
        $mancanti['Tabella movimenti_rapidi (voci rapide della prima nota)'] = [SQL_MOVIMENTI_RAPIDI];
    }
    return $mancanti;
}

const SQL_ESERCIZI_CHIUSI = "CREATE TABLE IF NOT EXISTS esercizi_chiusi (
  PREFISSO varchar(40) NOT NULL,
  ANNO int(11) NOT NULL,
  UTENTE varchar(60) DEFAULT NULL,
  DATA datetime DEFAULT NULL,
  PRIMARY KEY (PREFISSO, ANNO)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

const SQL_REGISTRO = "CREATE TABLE IF NOT EXISTS registro (
  ID int(11) NOT NULL AUTO_INCREMENT,
  DATA datetime NOT NULL,
  IDUTENTE int(11) DEFAULT NULL,
  UTENTE varchar(60) DEFAULT NULL,
  PREFISSO varchar(40) DEFAULT NULL,
  ANNO int(11) DEFAULT NULL,
  AZIONE varchar(60) NOT NULL,
  DETTAGLI text,
  INDIRIZZO varchar(45) DEFAULT NULL,
  PRIMARY KEY (ID),
  KEY IX_REGISTRO_DATA (DATA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

/** Voci "Movimenti rapidi" per societa' (prima creata da sql/2026-11-11_movimenti_rapidi.sql). */
const SQL_MOVIMENTI_RAPIDI = "CREATE TABLE IF NOT EXISTS movimenti_rapidi (
  ID int(11) NOT NULL AUTO_INCREMENT,
  IDSOCIETA int(11) NOT NULL,
  ETICHETTA varchar(60) NOT NULL,
  DARE varchar(20) NOT NULL,
  AVERE varchar(20) NOT NULL,
  ORDINE int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (ID),
  KEY IX_MOVIMENTI_RAPIDI_SOCIETA (IDSOCIETA, ORDINE)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

// ---------------------------------------------------------------------------
// Esercizi chiusi
// ---------------------------------------------------------------------------

function esercizio_chiuso(Contesto $ctx, string $prefissoSocieta, int $anno): bool
{
    static $cache = [];
    $k = "$prefissoSocieta.$anno";
    if (!isset($cache[$k])) {
        $cache[$k] = $ctx->tabellaEsiste('esercizi_chiusi')
            && (int)$ctx->scalare(
                'SELECT COUNT(*) FROM esercizi_chiusi WHERE PREFISSO = :p AND ANNO = :a',
                ['p' => $prefissoSocieta, 'a' => $anno]
            ) > 0;
    }
    return $cache[$k];
}

// ---------------------------------------------------------------------------
// Registro delle modifiche
// ---------------------------------------------------------------------------

/** Scrive una riga nel registro; senza la tabella non fa nulla. */
function registro_scrivi(Contesto $ctx, string $azione, array $dettagli = [], $utente = null)
{
    try {
        if (!$ctx->tabellaEsiste('registro')) {
            return;
        }
        $s = $_SESSION ?? [];
        $anno = null;
        try {
            $anno = $ctx->anno();
        } catch (Throwable $e) {
            $anno = null;
        }
        $ctx->esegui(
            'INSERT INTO registro (DATA, IDUTENTE, UTENTE, PREFISSO, ANNO, AZIONE, DETTAGLI, INDIRIZZO) '
            . 'VALUES (NOW(), :id, :u, :p, :a, :az, :d, :ip)',
            [
                'id' => isset($s['utente_id']) ? (int)$s['utente_id'] : null,
                'u' => $utente ?? ($s['nome'] ?? null),
                'p' => $s['prefisso'] ?? null,
                'a' => $anno,
                'az' => mb_substr($azione, 0, 60),
                'd' => $dettagli ? json_encode($dettagli, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) : null,
                'ip' => mb_substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            ]
        );
    } catch (Throwable $e) {
        // Il registro non deve mai far fallire l'operazione registrata.
        error_log('Parrocchia3web: registro non scritto: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------------------
// Backup: copia SQL di tutte le tabelle, da reimportare con phpMyAdmin
// ---------------------------------------------------------------------------

function backup_valore(PDO $db, $v): string
{
    if ($v === null) {
        return 'NULL';
    }
    if (is_int($v) || is_float($v)) {
        return (string)$v;
    }
    return $db->quote((string)$v);
}

/** Scrive il backup sull'output (va chiamata prima di qualsiasi altro output). */
function backup_scrivi(Contesto $ctx)
{
    $ctx->richiediAmministratore();
    $db = $ctx->db();
    $tabelle = array_column($ctx->righe(
        "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() "
        . "AND TABLE_TYPE = 'BASE TABLE' ORDER BY TABLE_NAME"
    ), 'TABLE_NAME');

    echo "-- Gestione Parrocchia: backup del database\n",
        '-- Creato il ', date('d/m/Y H:i'), ' da ', str_replace(["\r", "\n"], ' ', (string)($_SESSION['nome'] ?? '')), "\n",
        "-- Per ripristinarlo: phpMyAdmin > database > Importa.\n\n",
        "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n\n";
    foreach ($tabelle as $t) {
        $t = (string)$t;
        $q = '`' . str_replace('`', '``', $t) . '`';
        $crea = $ctx->riga("SHOW CREATE TABLE $q");
        echo "-- Tabella $t\nDROP TABLE IF EXISTS $q;\n", $crea['Create Table'] ?? '', ";\n";
        $st = $db->query("SELECT * FROM $q");
        $blocco = [];
        $colonne = null;
        while (($r = $st->fetch(PDO::FETCH_ASSOC)) !== false) {
            if ($colonne === null) {
                $colonne = '(' . implode(', ', array_map(function ($c) {
                    return '`' . str_replace('`', '``', (string)$c) . '`';
                }, array_keys($r))) . ')';
            }
            $blocco[] = '(' . implode(', ', array_map(function ($v) use ($db) {
                return backup_valore($db, $v);
            }, array_values($r))) . ')';
            if (count($blocco) >= 200) {
                echo "INSERT INTO $q $colonne VALUES\n", implode(",\n", $blocco), ";\n";
                $blocco = [];
            }
        }
        if ($blocco) {
            echo "INSERT INTO $q $colonne VALUES\n", implode(",\n", $blocco), ";\n";
        }
        echo "\n";
    }
    echo "SET FOREIGN_KEY_CHECKS = 1;\n";
}

return [
    /** Modifiche al database ancora da fare (pagina Impostazioni). */
    'sistema.aggiornamentiMancanti' => function (Contesto $ctx, Parametri $par): array {
        return array_keys(aggiornamenti_mancanti($ctx));
    },

    'sistema.aggiornaDatabase' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        $n = 0;
        foreach (aggiornamenti_mancanti($ctx) as $istruzioni) {
            foreach ($istruzioni as $sql) {
                $ctx->esegui($sql);
            }
            $n++;
        }
        // Il ruolo dell'amministratore che ha appena aggiornato vale da subito.
        if ($ctx->colonnaEsiste('utenti', 'RUOLO') || $n > 0) {
            $r = $ctx->scalare('SELECT RUOLO FROM utenti WHERE ID = :id', ['id' => $ctx->utenteId()]);
            if ($r !== null) {
                $_SESSION['ruolo'] = (string)$r;
            }
        }
        return $n;
    },

    // --- esercizi chiusi ---------------------------------------------------------
    'esercizio.chiuso' => function (Contesto $ctx, Parametri $par): bool {
        return esercizio_chiuso($ctx, $ctx->prefissoSocieta(), $par->intero('anno') ?? $ctx->anno());
    },

    'esercizio.chiudi' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        if (!$ctx->tabellaEsiste('esercizi_chiusi')) {
            throw new ApiErrore('Prima aggiornare il database da Impostazioni.');
        }
        $anno = $par->intero('anno') ?? $ctx->anno();
        return $ctx->esegui(
            'INSERT IGNORE INTO esercizi_chiusi (PREFISSO, ANNO, UTENTE, DATA) VALUES (:p, :a, :u, NOW())',
            ['p' => $ctx->prefissoSocieta(), 'a' => $anno, 'u' => (string)($ctx->sessione()['nome'] ?? '')]
        );
    },

    'esercizio.riapri' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        if (!$ctx->tabellaEsiste('esercizi_chiusi')) {
            return 0;
        }
        return $ctx->esegui(
            'DELETE FROM esercizi_chiusi WHERE PREFISSO = :p AND ANNO = :a',
            ['p' => $ctx->prefissoSocieta(), 'a' => $par->intero('anno') ?? $ctx->anno()]
        );
    },

    // --- registro -------------------------------------------------------------------
    'registro.elenco' => function (Contesto $ctx, Parametri $par): array {
        $ctx->richiediAmministratore();
        if (!$ctx->tabellaEsiste('registro')) {
            throw new ApiErrore('Il registro non e\' ancora attivo: aggiornare il database da Impostazioni.');
        }
        $p = [];
        $cond = [];
        $dal = $par->data('dal');
        $al = $par->data('al');
        if ($dal !== null) {
            $cond[] = 'DATA >= :dal';
            $p['dal'] = $dal . ' 00:00:00';
        }
        if ($al !== null) {
            $cond[] = 'DATA <= :al';
            $p['al'] = $al . ' 23:59:59';
        }
        $where = $cond ? 'WHERE ' . implode(' AND ', $cond) : '';
        $limite = max(1, min(5000, (int)($par->intero('limite') ?? 1000)));
        return $ctx->righe(
            "SELECT ID, DATA, UTENTE, PREFISSO, ANNO, AZIONE, DETTAGLI, INDIRIZZO FROM registro $where "
            . "ORDER BY ID DESC LIMIT $limite",
            $p
        );
    },
];
