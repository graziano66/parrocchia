<?php
/**
 * Esercizi contabili: tabelle replicate per anno con prefisso
 * PREFISSO societa' + anno (es. bv2026conti).
 */

declare(strict_types=1);

function anni_disponibili(Contesto $ctx, string $prefissoSocieta): array
{
    if ($prefissoSocieta === '') {
        return [];
    }
    valida_prefisso($prefissoSocieta);
    // LIKE: "_" e' un jolly, va protetto.
    $like = str_replace(['\\', '_', '%'], ['\\\\', '\\_', '\\%'], $prefissoSocieta) . '%conti';
    $righe = $ctx->righe(
        'SELECT TABLE_NAME FROM information_schema.TABLES '
        . 'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE :p ORDER BY TABLE_NAME',
        ['p' => $like]
    );
    $anni = [];
    $re = '/^' . preg_quote($prefissoSocieta, '/') . '([0-9]{4})conti$/';
    foreach ($righe as $r) {
        if (preg_match($re, (string)$r['TABLE_NAME'], $m)) {
            $anni[(int)$m[1]] = true;
        }
    }
    $lista = array_keys($anni);
    sort($lista);
    return $lista;
}

function crea_tabelle(Contesto $ctx, string $p) {
    $cap = "{$p}capitoli";
    $con = "{$p}conti";
    $mov = "{$p}movimenti";
    $sal = "{$p}saldi";

    $ctx->esegui("
CREATE TABLE IF NOT EXISTS `$cap` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `DESCRIZIONE` varchar(120) DEFAULT '*',
  `NOTE` varchar(120) DEFAULT '*',
  `ENTRATE` decimal(20,2) DEFAULT 0.00,
  `USCITE` decimal(20,2) DEFAULT 0.00,
  `SALDO` decimal(20,2) DEFAULT 0.00,
  PRIMARY KEY (`ID`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $ctx->esegui("
CREATE TABLE IF NOT EXISTS `$con` (
  `CONTO` varchar(20) NOT NULL DEFAULT '*',
  `DESCRIZIONE` varchar(120) DEFAULT '*',
  `NOTE` varchar(120) DEFAULT '*',
  `TIPOCONTO` int(11) DEFAULT 0,
  `VISIBILE` int(11) DEFAULT 0,
  PRIMARY KEY (`CONTO`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $ctx->esegui("
CREATE TABLE IF NOT EXISTS `$mov` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `IDCAPITOLO` int(11) NOT NULL,
  `DATA` date DEFAULT NULL,
  `DARE` varchar(20) DEFAULT NULL,
  `AVERE` varchar(20) DEFAULT NULL,
  `DESCRIZIONE` varchar(120) DEFAULT '*',
  `IMPORTO` decimal(20,2) DEFAULT 0.00,
  `COMMERCIALE` int(11) DEFAULT 0,
  PRIMARY KEY (`ID`),
  KEY `FK_{$p}MOV_1` (`IDCAPITOLO`),
  KEY `FK_{$p}MOV_2` (`DARE`),
  KEY `FK_{$p}MOV_3` (`AVERE`),
  KEY `IX_DATA` (`DATA`),
  KEY `IX_DARE_DATA` (`DARE`, `DATA`),
  KEY `IX_AVERE_DATA` (`AVERE`, `DATA`),
  CONSTRAINT `FK_{$p}MOV_1` FOREIGN KEY (`IDCAPITOLO`)
    REFERENCES `$cap` (`ID`) ON UPDATE CASCADE,
  CONSTRAINT `FK_{$p}MOV_2` FOREIGN KEY (`DARE`)
    REFERENCES `$con` (`CONTO`) ON UPDATE CASCADE,
  CONSTRAINT `FK_{$p}MOV_3` FOREIGN KEY (`AVERE`)
    REFERENCES `$con` (`CONTO`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $ctx->esegui("
CREATE TABLE IF NOT EXISTS `$sal` (
  `ID` int(11) NOT NULL AUTO_INCREMENT,
  `NOTE` varchar(120) DEFAULT '*',
  `CONTO` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`ID`),
  KEY `FK_{$p}SAL_1` (`CONTO`),
  CONSTRAINT `FK_{$p}SAL_1` FOREIGN KEY (`CONTO`)
    REFERENCES `$con` (`CONTO`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function copia_anagrafiche(Contesto $ctx, string $o, string $d) {
    $ctx->esegui(
        "INSERT IGNORE INTO `{$d}conti` (CONTO, DESCRIZIONE, NOTE, TIPOCONTO, VISIBILE) "
        . "SELECT CONTO, DESCRIZIONE, NOTE, TIPOCONTO, VISIBILE FROM `{$o}conti`"
    );
    $ctx->esegui(
        "INSERT IGNORE INTO `{$d}capitoli` (ID, DESCRIZIONE, NOTE, ENTRATE, USCITE, SALDO) "
        . "SELECT ID, DESCRIZIONE, NOTE, 0, 0, 0 FROM `{$o}capitoli`"
    );
    $ctx->esegui(
        "INSERT IGNORE INTO `{$d}saldi` (ID, NOTE, CONTO) SELECT ID, NOTE, CONTO FROM `{$o}saldi`"
    );
}

/**
 * Movimenti di "Riporto anno precedente" al 1 gennaio per i conti di
 * cassa/banca elencati nella tabella saldi dell'esercizio di origine.
 * Contropartita: conto "000", centro di costo 1 (come nell'app desktop).
 * I saldi a zero non generano riporti; un saldo negativo (es. conto in
 * rosso) diventa un riporto con DARE e AVERE invertiti e importo positivo.
 */
function genera_riporti(Contesto $ctx, string $o, string $d, int $anno): int
{
    $righe = $ctx->righe("
SELECT s.CONTO,
  COALESCE(SUM(CASE WHEN m.DARE  = s.CONTO THEN m.IMPORTO ELSE 0 END), 0)
  - COALESCE(SUM(CASE WHEN m.AVERE = s.CONTO THEN m.IMPORTO ELSE 0 END), 0) AS SALDO
FROM `{$o}saldi` s
LEFT JOIN `{$o}movimenti` m ON (m.DARE = s.CONTO OR m.AVERE = s.CONTO)
GROUP BY s.ID, s.CONTO
ORDER BY s.CONTO");

    $daRiportare = array_filter($righe, function ($r) {
        return (string)$r['CONTO'] !== '' && abs(round((float)$r['SALDO'], 2)) >= 0.01;
    });
    if (!$daRiportare) {
        return 0;
    }

    // Contropartita e centro di costo devono esistere nel nuovo esercizio
    // (vincoli FOREIGN KEY): meglio un messaggio chiaro che un errore SQL.
    if ($ctx->scalare("SELECT COUNT(*) FROM `{$d}conti` WHERE CONTO = '000'") == 0) {
        throw new ApiErrore(
            'Per i riporti serve il conto "000" (Riporto anno precedente) nel piano dei conti '
            . "dell'esercizio di origine."
        );
    }
    $capitolo = $ctx->scalare("SELECT ID FROM `{$d}capitoli` WHERE ID = 1")
        ?? $ctx->scalare("SELECT MIN(ID) FROM `{$d}capitoli`");
    if ($capitolo === null) {
        throw new ApiErrore("Per i riporti serve almeno un centro di costo nell'esercizio di origine.");
    }

    $n = 0;
    foreach ($daRiportare as $r) {
        $saldo = round((float)$r['SALDO'], 2);
        $positivo = $saldo > 0;
        $ctx->esegui(
            "INSERT INTO `{$d}movimenti` "
            . '(IDCAPITOLO, DATA, DARE, AVERE, DESCRIZIONE, IMPORTO, COMMERCIALE) '
            . "VALUES (:cap, :dt, :dare, :avere, 'Riporto anno precedente', :imp, 0)",
            [
                'cap' => (int)$capitolo,
                'dt' => sprintf('%04d-01-01', $anno),
                'dare' => $positivo ? $r['CONTO'] : '000',
                'avere' => $positivo ? '000' : $r['CONTO'],
                'imp' => abs($saldo),
            ]
        );
        $n++;
    }
    return $n;
}

/** Elimina le tabelle di un esercizio (solo per annullare una creazione fallita). */
function elimina_tabelle(Contesto $ctx, string $p)
{
    // Prima le tabelle che hanno FOREIGN KEY verso le altre.
    foreach (['movimenti', 'saldi', 'conti', 'capitoli'] as $t) {
        try {
            $ctx->esegui("DROP TABLE IF EXISTS `{$p}{$t}`");
        } catch (Throwable $e) {
            error_log("Parrocchia3web: impossibile eliminare {$p}{$t}: " . $e->getMessage());
        }
    }
}

return [
    /**
     * Anni disponibili. Senza "prefisso" quelli della societa' dell'utente;
     * con "prefisso" (pagina Societa') solo per l'amministratore.
     */
    'esercizio.anni' => function (Contesto $ctx, Parametri $par): array {
        $prefisso = $par->testo('prefisso');
        if ($prefisso !== null && $prefisso !== $ctx->prefissoSocieta()) {
            $ctx->richiediAmministratore();
        }
        return anni_disponibili($ctx, $prefisso ?? $ctx->prefissoSocieta());
    },

    'esercizio.esiste' => function (Contesto $ctx, Parametri $par): bool {
        return $ctx->tabellaEsiste($ctx->prefisso($par->intero('anno')) . 'conti');
    },

    /**
     * Crea l'esercizio "anno" della societa' dell'utente. Con "origine"
     * copia piano dei conti, centri di costo, conti di saldo e genera i
     * riporti di apertura da quell'esercizio.
     */
    'esercizio.crea' => function (Contesto $ctx, Parametri $par): array {
        $anno = $par->intero('anno');
        if ($anno === null || $anno < 1900 || $anno > 2999) {
            throw new ApiErrore('Anno non valido.');
        }
        $d = $ctx->prefisso($anno);
        // Un esercizio gia' esistente (anche solo in parte) non si ricrea: si
        // duplicherebbero anagrafiche e riporti. Questo controllo garantisce
        // anche che, in caso di errore, si eliminino solo tabelle nuove.
        foreach (['conti', 'capitoli', 'movimenti', 'saldi'] as $t) {
            if ($ctx->tabellaEsiste($d . $t)) {
                throw new ApiErrore("L'esercizio $anno esiste gia' (tabella $d$t presente).");
            }
        }

        $origine = $par->intero('origine');
        $o = null;
        if ($origine !== null) {
            $o = $ctx->prefisso($origine);
            if (!$ctx->tabellaEsiste("{$o}conti")) {
                throw new ApiErrore("L'esercizio di origine $origine non esiste.");
            }
        }

        // CREATE TABLE in MySQL chiude da solo ogni transazione: se qualcosa
        // va storto le tabelle appena create si eliminano, cosi' l'esercizio
        // si puo' ricreare da capo invece di restare a meta' (senza riporti).
        $riporti = 0;
        $db = $ctx->db();
        try {
            crea_tabelle($ctx, $d);
            if ($o !== null) {
                $db->beginTransaction();
                copia_anagrafiche($ctx, $o, $d);
                $riporti = genera_riporti($ctx, $o, $d, $anno);
                $db->commit();
            }
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            elimina_tabelle($ctx, $d);
            throw $e;
        }
        return ['riporti' => $riporti];
    },

    /** Tabelle del database (pagina Impostazioni). */
    'esercizio.tabelle' => function (Contesto $ctx, Parametri $par): array {
        $righe = $ctx->righe(
            'SELECT TABLE_NAME FROM information_schema.TABLES '
            . 'WHERE TABLE_SCHEMA = DATABASE() ORDER BY TABLE_NAME'
        );
        $nomi = array_map(function ($r) {
            return (string)$r['TABLE_NAME'];
        }, $righe);
        if ($ctx->amministratore()) {
            return $nomi;
        }
        // Gli altri utenti vedono solo le tabelle della propria societa'.
        $p = $ctx->prefissoSocieta();
        return array_values(array_filter($nomi, function ($n) use ($p) {
            return strpos($n, $p) === 0;
        }));
    },
];
