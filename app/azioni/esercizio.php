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

    $n = 0;
    foreach ($righe as $r) {
        if ((string)$r['CONTO'] === '') {
            continue;
        }
        $ctx->esegui(
            "INSERT INTO `{$d}movimenti` "
            . '(IDCAPITOLO, DATA, DARE, AVERE, DESCRIZIONE, IMPORTO, COMMERCIALE) '
            . "VALUES (1, :dt, :dare, '000', 'Riporto anno precedente', :imp, 0)",
            ['dt' => sprintf('%04d-01-01', $anno), 'dare' => $r['CONTO'], 'imp' => $r['SALDO']]
        );
        $n++;
    }
    return $n;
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
        crea_tabelle($ctx, $d);

        $riporti = 0;
        $origine = $par->intero('origine');
        if ($origine !== null) {
            $o = $ctx->prefisso($origine);
            if (!$ctx->tabellaEsiste("{$o}conti")) {
                throw new ApiErrore("L'esercizio di origine $origine non esiste.");
            }
            copia_anagrafiche($ctx, $o, $d);
            $riporti = genera_riporti($ctx, $o, $d, $anno);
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
