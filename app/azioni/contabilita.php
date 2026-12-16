<?php
/**
 * Archivi dell'esercizio: piano dei conti, centri di costo, prima nota,
 * conti monitorati (saldi). Le tabelle sono sempre quelle della societa'
 * dell'utente e dell'anno indicato nella richiesta.
 */

declare(strict_types=1);

function select_movimenti(Contesto $ctx): string
{
    $m = $ctx->tabella('movimenti');
    $k = $ctx->tabella('capitoli');
    $c = $ctx->tabella('conti');
    return "
SELECT m.ID, m.IDCAPITOLO, m.DATA, m.DARE, m.AVERE, m.DESCRIZIONE,
       m.IMPORTO, m.COMMERCIALE,
       k.DESCRIZIONE AS CAPITOLO,
       cd.DESCRIZIONE AS DAREDESC,
       ca.DESCRIZIONE AS AVEREDESC
FROM $m m
LEFT JOIN $k k  ON k.ID = m.IDCAPITOLO
LEFT JOIN $c cd ON cd.CONTO = m.DARE
LEFT JOIN $c ca ON ca.CONTO = m.AVERE ";
}

/**
 * Campi di un movimento in ingresso (inserimento/modifica), validati:
 * data dentro l'anno dell'esercizio, importo positivo, DARE e AVERE diversi,
 * conti esistenti e non di raggruppamento, centro di costo esistente.
 */
function campi_movimento(Contesto $ctx, Parametri $par): array
{
    $data = $par->data('data');
    if ($data === null) {
        throw new ApiErrore('Indicare una data valida.');
    }
    $anno = $ctx->anno();
    if ((int)substr($data, 0, 4) !== $anno) {
        throw new ApiErrore("La data deve essere dentro l'esercizio $anno.");
    }

    $importo = round((float)$par->numero('importo', 0.0), 2);
    if ($importo <= 0) {
        throw new ApiErrore("L'importo deve essere maggiore di zero.");
    }

    $dare = trim((string)$par->testo('dare', ''));
    $avere = trim((string)$par->testo('avere', ''));
    if ($dare === '' || $avere === '') {
        throw new ApiErrore('Selezionare sia il conto DARE che il conto AVERE.');
    }
    if ($dare === $avere) {
        throw new ApiErrore('DARE e AVERE non possono coincidere.');
    }
    $c = $ctx->tabella('conti');
    $tipi = [];
    foreach ($ctx->righe("SELECT CONTO, TIPOCONTO FROM $c WHERE CONTO IN (:d, :a)", ['d' => $dare, 'a' => $avere]) as $r) {
        $tipi[(string)$r['CONTO']] = (int)$r['TIPOCONTO'];
    }
    foreach (['DARE' => $dare, 'AVERE' => $avere] as $lato => $conto) {
        if (!isset($tipi[$conto])) {
            throw new ApiErrore("Il conto $lato \"$conto\" non esiste nel piano dei conti.");
        }
        if ($tipi[$conto] === 10) {
            throw new ApiErrore("Il conto $lato \"$conto\" e' un raggruppamento: scegliere un sottoconto.");
        }
    }

    $cap = $par->intero('idCapitolo');
    $k = $ctx->tabella('capitoli');
    if ($cap === null || $ctx->scalare("SELECT COUNT(*) FROM $k WHERE ID = :id", ['id' => $cap]) == 0) {
        throw new ApiErrore('Scegliere un centro di costo valido.');
    }

    return [
        'cap' => $cap,
        'dt' => $data,
        'dare' => $dare,
        'avere' => $avere,
        'desc' => $par->testo('descrizione', ''),
        'imp' => $importo,
        'comm' => $par->intero('commerciale', 0),
    ];
}

function campi_conto(Parametri $par): array
{
    return [
        'c' => $par->obbligatorio('conto'),
        'd' => $par->testo('descrizione', ''),
        'n' => $par->testo('note', '*'),
        't' => $par->intero('tipoConto', 0),
        'v' => $par->intero('visibile', 1),
    ];
}

/** La tabella movimenti_rapidi si crea da Impostazioni > Aggiorna database. */
function richiedi_movimenti_rapidi(Contesto $ctx)
{
    if (!$ctx->tabellaEsiste('movimenti_rapidi')) {
        throw new ApiErrore(
            "Tabella movimenti_rapidi mancante: l'amministratore deve eseguire "
            . 'Impostazioni > Aggiorna database.'
        );
    }
}

/** Lunghezza massima di movimenti_rapidi.ETICHETTA (dalla struttura della tabella). */
function lunghezza_etichetta_rapida(Contesto $ctx): int
{
    static $n = null;
    if ($n === null) {
        $n = (int)$ctx->scalare(
            'SELECT CHARACTER_MAXIMUM_LENGTH FROM INFORMATION_SCHEMA.COLUMNS '
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'movimenti_rapidi' AND COLUMN_NAME = 'ETICHETTA'"
        );
        if ($n <= 0) {
            $n = 60;
        }
    }
    return $n;
}

/**
 * Campi di una voce di "Movimenti rapidi", controllati come un movimento:
 * etichetta obbligatoria, DARE e AVERE indicati, diversi ed esistenti nel
 * piano dei conti dell'esercizio aperto. ORDINE null = non indicato.
 */
function campi_movimento_rapido(Contesto $ctx, Parametri $par): array
{
    $etichetta = trim($par->testo('etichetta', ''));
    if ($etichetta === '') {
        throw new ApiErrore("L'etichetta e' obbligatoria.");
    }
    $max = lunghezza_etichetta_rapida($ctx);
    if (mb_strlen($etichetta) > $max) {
        throw new ApiErrore("L'etichetta puo' avere al massimo $max caratteri.");
    }
    $dare = trim($par->testo('dare', ''));
    $avere = trim($par->testo('avere', ''));
    if ($dare === '' || $avere === '') {
        throw new ApiErrore('Selezionare sia il conto DARE che il conto AVERE.');
    }
    if ($dare === $avere) {
        throw new ApiErrore('DARE e AVERE non possono coincidere.');
    }
    $t = $ctx->tabella('conti');
    foreach ([$dare, $avere] as $c) {
        if ((int)$ctx->scalare("SELECT COUNT(*) FROM $t WHERE CONTO = :c", ['c' => $c]) === 0) {
            throw new ApiErrore("Il conto $c non esiste nel piano dei conti " . $ctx->anno() . '.');
        }
    }
    return [
        's' => (int)$ctx->sessione()['societa_id'],
        'e' => $etichetta,
        'd' => $dare,
        'a' => $avere,
        'o' => $par->intero('ordine'),
    ];
}

function campi_capitolo(Parametri $par): array
{
    return [
        'd' => $par->testo('descrizione', ''),
        'n' => $par->testo('note', '*'),
        'e' => $par->numero('entrate', 0.0),
        'u' => $par->numero('uscite', 0.0),
        's' => $par->numero('saldo', 0.0),
    ];
}

return [
    // --- piano dei conti -------------------------------------------------------
    'conti.elenco' => function (Contesto $ctx, Parametri $par): array {
        $t = $ctx->tabella('conti');
        $where = $par->booleano('soloVisibili') ? 'WHERE VISIBILE = 1 AND TIPOCONTO <> 10' : '';
        return $ctx->righe("SELECT CONTO, DESCRIZIONE, NOTE, TIPOCONTO, VISIBILE FROM $t $where ORDER BY CONTO");
    },

    'conti.perCodice' => function (Contesto $ctx, Parametri $par) {
        $t = $ctx->tabella('conti');
        return $ctx->riga(
            "SELECT CONTO, DESCRIZIONE, NOTE, TIPOCONTO, VISIBILE FROM $t WHERE CONTO = :c",
            ['c' => $par->obbligatorio('conto')]
        );
    },

    'conti.inserisci' => function (Contesto $ctx, Parametri $par): int {
        $t = $ctx->tabella('conti');
        return $ctx->esegui(
            "INSERT INTO $t (CONTO, DESCRIZIONE, NOTE, TIPOCONTO, VISIBILE) VALUES (:c, :d, :n, :t, :v)",
            campi_conto($par)
        );
    },

    /** Se cambia il codice, la ON UPDATE CASCADE aggiorna movimenti e saldi. */
    'conti.aggiorna' => function (Contesto $ctx, Parametri $par): int {
        $t = $ctx->tabella('conti');
        $p = campi_conto($par);
        $p['old'] = $par->testo('codiceOriginale') ?? $p['c'];
        return $ctx->esegui(
            "UPDATE $t SET CONTO = :c, DESCRIZIONE = :d, NOTE = :n, TIPOCONTO = :t, VISIBILE = :v WHERE CONTO = :old",
            $p
        );
    },

    'conti.elimina' => function (Contesto $ctx, Parametri $par): int {
        $t = $ctx->tabella('conti');
        return $ctx->esegui("DELETE FROM $t WHERE CONTO = :c", ['c' => $par->obbligatorio('conto')]);
    },

    'conti.usatoInMovimenti' => function (Contesto $ctx, Parametri $par): int {
        $m = $ctx->tabella('movimenti');
        return (int)$ctx->scalare(
            "SELECT COUNT(*) FROM $m WHERE DARE = :c OR AVERE = :c",
            ['c' => $par->obbligatorio('conto')]
        );
    },

    // --- centri di costo -------------------------------------------------------
    'capitoli.elenco' => function (Contesto $ctx, Parametri $par): array {
        $t = $ctx->tabella('capitoli');
        return $ctx->righe("SELECT ID, DESCRIZIONE, NOTE, ENTRATE, USCITE, SALDO FROM $t ORDER BY ID");
    },

    'capitoli.inserisci' => function (Contesto $ctx, Parametri $par): int {
        $t = $ctx->tabella('capitoli');
        return $ctx->inserisci(
            "INSERT INTO $t (DESCRIZIONE, NOTE, ENTRATE, USCITE, SALDO) VALUES (:d, :n, :e, :u, :s)",
            campi_capitolo($par)
        );
    },

    'capitoli.aggiorna' => function (Contesto $ctx, Parametri $par): int {
        $t = $ctx->tabella('capitoli');
        $p = campi_capitolo($par);
        $p['id'] = $par->intero('id');
        return $ctx->esegui(
            "UPDATE $t SET DESCRIZIONE = :d, NOTE = :n, ENTRATE = :e, USCITE = :u, SALDO = :s WHERE ID = :id",
            $p
        );
    },

    'capitoli.elimina' => function (Contesto $ctx, Parametri $par): int {
        $t = $ctx->tabella('capitoli');
        return $ctx->esegui("DELETE FROM $t WHERE ID = :id", ['id' => $par->intero('id')]);
    },

    'capitoli.usatoInMovimenti' => function (Contesto $ctx, Parametri $par): int {
        $m = $ctx->tabella('movimenti');
        return (int)$ctx->scalare(
            "SELECT COUNT(*) FROM $m WHERE IDCAPITOLO = :id",
            ['id' => $par->intero('id')]
        );
    },

    // --- movimenti rapidi -------------------------------------------------------
    /** Voci di "Movimenti rapidi" della societa' dell'utente (non dipendono dall'anno). */
    'movimentiRapidi.elenco' => function (Contesto $ctx, Parametri $par): array {
        richiedi_movimenti_rapidi($ctx);
        return $ctx->righe(
            'SELECT ID, ETICHETTA, DARE, AVERE, ORDINE FROM movimenti_rapidi '
            . 'WHERE IDSOCIETA = :s ORDER BY ORDINE, ID',
            ['s' => (int)$ctx->sessione()['societa_id']]
        );
    },

    'movimentiRapidi.lunghezzaEtichetta' => function (Contesto $ctx, Parametri $par): int {
        return lunghezza_etichetta_rapida($ctx);
    },

    'movimentiRapidi.inserisci' => function (Contesto $ctx, Parametri $par): int {
        richiedi_movimenti_rapidi($ctx);
        $p = campi_movimento_rapido($ctx, $par);
        if ($p['o'] === null) {
            // Senza ordine indicato la voce va in fondo all'elenco.
            $p['o'] = (int)$ctx->scalare(
                'SELECT COALESCE(MAX(ORDINE), 0) + 1 FROM movimenti_rapidi WHERE IDSOCIETA = :s',
                ['s' => $p['s']]
            );
        }
        return $ctx->inserisci(
            'INSERT INTO movimenti_rapidi (IDSOCIETA, ETICHETTA, DARE, AVERE, ORDINE) VALUES (:s, :e, :d, :a, :o)',
            $p
        );
    },

    /** Si modificano solo le voci della societa' dell'utente. */
    'movimentiRapidi.aggiorna' => function (Contesto $ctx, Parametri $par): int {
        richiedi_movimenti_rapidi($ctx);
        $p = campi_movimento_rapido($ctx, $par);
        $p['id'] = (int)$par->intero('id');
        $sql = 'UPDATE movimenti_rapidi SET ETICHETTA = :e, DARE = :d, AVERE = :a'
            . ($p['o'] === null ? '' : ', ORDINE = :o') . ' WHERE ID = :id AND IDSOCIETA = :s';
        if ($p['o'] === null) {
            unset($p['o']);
        }
        return $ctx->esegui($sql, $p);
    },

    'movimentiRapidi.elimina' => function (Contesto $ctx, Parametri $par): int {
        richiedi_movimenti_rapidi($ctx);
        return $ctx->esegui(
            'DELETE FROM movimenti_rapidi WHERE ID = :id AND IDSOCIETA = :s',
            ['id' => (int)$par->intero('id'), 's' => (int)$ctx->sessione()['societa_id']]
        );
    },

    // --- prima nota ------------------------------------------------------------
    'movimenti.elenco' => function (Contesto $ctx, Parametri $par): array {
        $p = [];
        $cond = condizioni_periodo($par, $p);
        if ($par->ha('idCapitolo')) {
            $cond[] = 'm.IDCAPITOLO = :cap';
            $p['cap'] = $par->intero('idCapitolo');
        }
        $conto = $par->testo('conto', '');
        if ($conto !== '') {
            $cond[] = '(m.DARE = :cnt OR m.AVERE = :cnt)';
            $p['cnt'] = $conto;
        }
        if ($par->ha('importoMin')) {
            $cond[] = 'm.IMPORTO >= :impmin';
            $p['impmin'] = $par->numero('importoMin');
        }
        if ($par->ha('importoMax')) {
            $cond[] = 'm.IMPORTO <= :impmax';
            $p['impmax'] = $par->numero('importoMax');
        }
        $testo = trim($par->testo('testo', ''));
        if ($testo !== '') {
            $cond[] = 'm.DESCRIZIONE LIKE :txt';
            $p['txt'] = '%' . $testo . '%';
        }
        $where = $cond ? 'WHERE ' . implode(' AND ', $cond) : '';
        $limite = $par->intero('limite');
        $lim = $limite !== null && $limite > 0 ? 'LIMIT ' . $limite : '';
        return $ctx->righe(select_movimenti($ctx) . "$where ORDER BY m.DATA DESC, m.ID DESC $lim", $p);
    },

    'movimenti.perId' => function (Contesto $ctx, Parametri $par) {
        return $ctx->riga(select_movimenti($ctx) . 'WHERE m.ID = :id', ['id' => $par->intero('id')]);
    },

    'movimenti.inserisci' => function (Contesto $ctx, Parametri $par): int {
        $m = $ctx->tabella('movimenti');
        return $ctx->inserisci(
            "INSERT INTO $m (IDCAPITOLO, DATA, DARE, AVERE, DESCRIZIONE, IMPORTO, COMMERCIALE) "
            . 'VALUES (:cap, :dt, :dare, :avere, :desc, :imp, :comm)',
            campi_movimento($ctx, $par)
        );
    },

    'movimenti.aggiorna' => function (Contesto $ctx, Parametri $par): int {
        $m = $ctx->tabella('movimenti');
        $p = campi_movimento($ctx, $par);
        $p['id'] = $par->intero('id');
        return $ctx->esegui(
            "UPDATE $m SET IDCAPITOLO = :cap, DATA = :dt, DARE = :dare, AVERE = :avere, "
            . 'DESCRIZIONE = :desc, IMPORTO = :imp, COMMERCIALE = :comm WHERE ID = :id',
            $p
        );
    },

    'movimenti.elimina' => function (Contesto $ctx, Parametri $par): int {
        $m = $ctx->tabella('movimenti');
        return $ctx->esegui("DELETE FROM $m WHERE ID = :id", ['id' => $par->intero('id')]);
    },

    'movimenti.totali' => function (Contesto $ctx, Parametri $par) {
        $m = $ctx->tabella('movimenti');
        $c = $ctx->tabella('conti');
        return $ctx->riga("
SELECT
  COALESCE(SUM(CASE WHEN ca.TIPOCONTO = 1  THEN m.IMPORTO ELSE 0 END), 0) AS ENTRATE,
  COALESCE(SUM(CASE WHEN cd.TIPOCONTO = -1 THEN m.IMPORTO ELSE 0 END), 0) AS USCITE,
  COUNT(*) AS N
FROM $m m
LEFT JOIN $c cd ON cd.CONTO = m.DARE
LEFT JOIN $c ca ON ca.CONTO = m.AVERE");
    },

    // --- conti monitorati (saldi) ----------------------------------------------
    'saldi.elenco' => function (Contesto $ctx, Parametri $par): array {
        $s = $ctx->tabella('saldi');
        $c = $ctx->tabella('conti');
        $m = $ctx->tabella('movimenti');
        $p = [];
        $al = $par->data('al');
        $filtro = '';
        if ($al !== null) {
            $filtro = 'AND m.DATA <= :al';
            $p['al'] = $al;
        }
        return $ctx->righe("
SELECT s.ID, s.CONTO, s.NOTE, c.DESCRIZIONE,
  COALESCE(SUM(CASE WHEN m.DARE  = s.CONTO THEN m.IMPORTO ELSE 0 END), 0) AS TOTDARE,
  COALESCE(SUM(CASE WHEN m.AVERE = s.CONTO THEN m.IMPORTO ELSE 0 END), 0) AS TOTAVERE
FROM $s s
LEFT JOIN $c c ON c.CONTO = s.CONTO
LEFT JOIN $m m ON (m.DARE = s.CONTO OR m.AVERE = s.CONTO) $filtro
GROUP BY s.ID, s.CONTO, s.NOTE, c.DESCRIZIONE
ORDER BY s.CONTO", $p);
    },

    'saldi.inserisci' => function (Contesto $ctx, Parametri $par): int {
        $s = $ctx->tabella('saldi');
        return $ctx->inserisci(
            "INSERT INTO $s (NOTE, CONTO) VALUES (:n, :c)",
            ['n' => $par->testo('note', '*'), 'c' => $par->obbligatorio('conto')]
        );
    },

    'saldi.aggiorna' => function (Contesto $ctx, Parametri $par): int {
        $s = $ctx->tabella('saldi');
        return $ctx->esegui(
            "UPDATE $s SET NOTE = :n, CONTO = :c WHERE ID = :id",
            ['n' => $par->testo('note', '*'), 'c' => $par->obbligatorio('conto'), 'id' => $par->intero('id')]
        );
    },

    'saldi.elimina' => function (Contesto $ctx, Parametri $par): int {
        $s = $ctx->tabella('saldi');
        return $ctx->esegui("DELETE FROM $s WHERE ID = :id", ['id' => $par->intero('id')]);
    },

    /** Estratto conto con importi in dare/avere, fino alla data "al". */
    'saldi.mastrino' => function (Contesto $ctx, Parametri $par): array {
        $m = $ctx->tabella('movimenti');
        $p = ['c' => $par->obbligatorio('conto')];
        $al = $par->data('al');
        $filtro = '';
        if ($al !== null) {
            $filtro = 'AND m.DATA <= :al';
            $p['al'] = $al;
        }
        return $ctx->righe("
SELECT m.ID, m.DATA, m.DESCRIZIONE, m.IMPORTO, m.DARE, m.AVERE,
       CASE WHEN m.DARE  = :c THEN m.IMPORTO ELSE 0 END AS DAREIMP,
       CASE WHEN m.AVERE = :c THEN m.IMPORTO ELSE 0 END AS AVEREIMP
FROM $m m
WHERE (m.DARE = :c OR m.AVERE = :c) $filtro
ORDER BY m.DATA, m.ID", $p);
    },
];
