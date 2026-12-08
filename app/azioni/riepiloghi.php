<?php
/**
 * Bilancio e Riepilogo schede. Convenzione (come nell'app desktop):
 * ENTRATA quando il conto in AVERE ha TIPOCONTO = 1, USCITA quando il conto
 * in DARE ha TIPOCONTO = -1; i giroconti fra patrimoniali non contano.
 */

declare(strict_types=1);

function bilancio_per_capitolo(Contesto $ctx, Parametri $par): array
{
    $m = $ctx->tabella('movimenti');
    $k = $ctx->tabella('capitoli');
    $c = $ctx->tabella('conti');
    $p = [];
    $cond = condizioni_periodo($par, $p);
    $periodo = $cond ? 'AND ' . implode(' AND ', $cond) : '';
    return $ctx->righe("
SELECT k.ID, k.DESCRIZIONE,
  COALESCE(SUM(CASE WHEN ca.TIPOCONTO = 1  THEN m.IMPORTO ELSE 0 END), 0) AS ENTRATE,
  COALESCE(SUM(CASE WHEN cd.TIPOCONTO = -1 THEN m.IMPORTO ELSE 0 END), 0) AS USCITE,
  COUNT(m.ID) AS N
FROM $k k
LEFT JOIN $m m  ON m.IDCAPITOLO = k.ID $periodo
LEFT JOIN $c cd ON cd.CONTO = m.DARE
LEFT JOIN $c ca ON ca.CONTO = m.AVERE
GROUP BY k.ID, k.DESCRIZIONE
ORDER BY k.ID", $p);
}

return [
    'bilancio.perCapitolo' => function (Contesto $ctx, Parametri $par): array {
        return bilancio_per_capitolo($ctx, $par);
    },

    'bilancio.perConto' => function (Contesto $ctx, Parametri $par): array {
        $m = $ctx->tabella('movimenti');
        $c = $ctx->tabella('conti');
        $p = [];
        $cond = condizioni_periodo($par, $p);
        if ($par->ha('idCapitolo')) {
            $cond[] = 'm.IDCAPITOLO = :cap';
            $p['cap'] = $par->intero('idCapitolo');
        }
        $filtri = $cond ? 'AND ' . implode(' AND ', $cond) : '';
        return $ctx->righe("
SELECT c.CONTO, c.DESCRIZIONE, c.TIPOCONTO,
  COALESCE(SUM(CASE WHEN m.AVERE = c.CONTO AND c.TIPOCONTO = 1
                    THEN m.IMPORTO ELSE 0 END), 0) AS ENTRATE,
  COALESCE(SUM(CASE WHEN m.DARE  = c.CONTO AND c.TIPOCONTO = -1
                    THEN m.IMPORTO ELSE 0 END), 0) AS USCITE,
  COUNT(m.ID) AS N
FROM $c c
LEFT JOIN $m m ON (m.DARE = c.CONTO OR m.AVERE = c.CONTO) $filtri
WHERE c.TIPOCONTO IN (1, -1)
GROUP BY c.CONTO, c.DESCRIZIONE, c.TIPOCONTO
HAVING N > 0
ORDER BY c.CONTO", $p);
    },

    /** Riscrive i totali dei centri di costo, tutto in una transazione. */
    'bilancio.aggiornaTotaliCapitoli' => function (Contesto $ctx, Parametri $par): int {
        $righe = bilancio_per_capitolo($ctx, $par);
        $k = $ctx->tabella('capitoli');
        $db = $ctx->db();
        $db->beginTransaction();
        try {
            $st = $db->prepare("UPDATE $k SET ENTRATE = :e, USCITE = :u, SALDO = :s WHERE ID = :id");
            foreach ($righe as $r) {
                $e = (float)$r['ENTRATE'];
                $u = (float)$r['USCITE'];
                $st->execute(['e' => $e, 'u' => $u, 's' => $e - $u, 'id' => (int)$r['ID']]);
            }
            $db->commit();
        } catch (Throwable $ex) {
            $db->rollBack();
            throw $ex;
        }
        return count($righe);
    },

    'bilancio.anomalie' => function (Contesto $ctx, Parametri $par): array {
        $m = $ctx->tabella('movimenti');
        $k = $ctx->tabella('capitoli');
        return $ctx->righe("
SELECT m.ID, m.DATA, m.DESCRIZIONE, m.IMPORTO, m.DARE, m.AVERE,
  CASE
    WHEN m.DARE IS NULL OR m.AVERE IS NULL THEN 'Conto DARE/AVERE mancante'
    WHEN m.DARE = m.AVERE THEN 'DARE e AVERE coincidono'
    WHEN m.IMPORTO = 0 THEN 'Importo a zero'
    ELSE 'Capitolo non valido'
  END AS PROBLEMA
FROM $m m
LEFT JOIN $k k ON k.ID = m.IDCAPITOLO
WHERE m.DARE IS NULL OR m.AVERE IS NULL OR m.DARE = m.AVERE
   OR m.IMPORTO = 0 OR k.ID IS NULL
ORDER BY m.DATA, m.ID");
    },

    /** Totali per conto (tutto il piano dei conti, anche a zero). */
    'riepilogo.perConto' => function (Contesto $ctx, Parametri $par): array {
        $m = $ctx->tabella('movimenti');
        $c = $ctx->tabella('conti');
        $p = [];
        $cond = condizioni_periodo($par, $p);
        $periodo = $cond ? 'AND ' . implode(' AND ', $cond) : '';
        return $ctx->righe("
SELECT c.CONTO, c.DESCRIZIONE, c.NOTE,
  COALESCE(SUM(CASE WHEN m.DARE  = c.CONTO THEN m.IMPORTO ELSE 0 END), 0) AS TOTDARE,
  COALESCE(SUM(CASE WHEN m.AVERE = c.CONTO THEN m.IMPORTO ELSE 0 END), 0) AS TOTAVERE
FROM $c c
LEFT JOIN $m m ON (m.DARE = c.CONTO OR m.AVERE = c.CONTO) $periodo
GROUP BY c.CONTO, c.DESCRIZIONE, c.NOTE
ORDER BY c.CONTO", $p);
    },

    /** Totali per coppia conto / centro di costo con almeno un movimento. */
    'riepilogo.perContoECapitolo' => function (Contesto $ctx, Parametri $par): array {
        $m = $ctx->tabella('movimenti');
        $c = $ctx->tabella('conti');
        $k = $ctx->tabella('capitoli');
        $p = [];
        $cond = condizioni_periodo($par, $p);
        $where = $cond ? 'WHERE ' . implode(' AND ', $cond) : '';
        return $ctx->righe("
SELECT c.CONTO, c.DESCRIZIONE AS CONTODESC,
       m.IDCAPITOLO, k.DESCRIZIONE AS CAPDESC,
  COALESCE(SUM(CASE WHEN m.DARE  = c.CONTO THEN m.IMPORTO ELSE 0 END), 0) AS TOTDARE,
  COALESCE(SUM(CASE WHEN m.AVERE = c.CONTO THEN m.IMPORTO ELSE 0 END), 0) AS TOTAVERE
FROM $c c
JOIN $m m ON (m.DARE = c.CONTO OR m.AVERE = c.CONTO)
LEFT JOIN $k k ON k.ID = m.IDCAPITOLO
$where
GROUP BY c.CONTO, c.DESCRIZIONE, m.IDCAPITOLO, k.DESCRIZIONE
ORDER BY c.CONTO, m.IDCAPITOLO", $p);
    },
];
