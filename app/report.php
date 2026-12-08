<?php
/**
 * Stampa ed esportazione CSV delle tabelle.
 *
 * Stampa: pagina A4 pronta per il browser (anteprima a video, poi
 * "Stampa" oppure "Salva come PDF"), con intestazione e titoli delle colonne
 * ripetuti su ogni pagina e i totali in fondo: lo stesso impianto del PDF
 * generato dalla versione Flutter (core/stampa.dart).
 *
 * CSV "all'italiana" come core/csv.dart: separatore ";", fine riga CRLF e
 * BOM UTF-8 in testa (senza, Excel sbaglia le lettere accentate).
 */

declare(strict_types=1);

/** Solo le colonne con un titolo (la colonna dei pulsanti non ne ha). */
function colonne_report(array $colonne): array
{
    return array_values(array_filter($colonne, function ($c) {
        return ($c['titolo'] ?? '') !== '';
    }));
}

function csv_campo(string $v): string
{
    $t = str_replace(["\r", "\n"], ' ', $v);
    // Un testo che inizia con = + - @ (o tab) Excel lo esegue come formula:
    // un apostrofo davanti lo fa restare testo. Gli importi negativi
    // ("-1.234,50") restano numeri.
    if ($t !== '' && strpbrk($t[0], "=+-@\t") !== false && !preg_match('/^-?[0-9.,]+$/', $t)) {
        $t = "'" . $t;
    }
    if (strpbrk($t, ';"') !== false) {
        return '"' . str_replace('"', '""', $t) . '"';
    }
    return $t;
}

/** Fa scaricare il CSV ed esce. */
function report_csv(string $nomeFile, array $colonne, array $righe)
{
    $colonne = colonne_report($colonne);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nomeFile . '.csv"');
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBF";
    $titoli = [];
    foreach ($colonne as $c) {
        $titoli[] = csv_campo($c['titolo']);
    }
    echo implode(';', $titoli), "\r\n";
    foreach ($righe as $r) {
        $celle = [];
        foreach ($colonne as $c) {
            $f = $c['csv'] ?? $c['testo'];
            $celle[] = csv_campo((string)$f($r));
        }
        echo implode(';', $celle), "\r\n";
    }
    exit;
}

/**
 * Mostra la pagina di stampa ed esce.
 *
 * @param array $r titolo, file, intestazione[], colonne, righe, pie[],
 *                 pesi[] (larghezze relative), classe_riga fn($riga)
 */
function report_stampa(array $r)
{
    $colonne = colonne_report($r['colonne']);
    $pesi = $r['pesi'] ?? [];
    $tot = 0.0;
    $larg = [];
    foreach ($colonne as $i => $c) {
        $p = isset($pesi[$i]) ? (float)$pesi[$i] : (!empty($c['num']) ? 1.0 : 2.0);
        $larg[$i] = $p;
        $tot += $p;
    }
    $n = count($colonne);

    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8">',
        '<meta name="viewport" content="width=device-width, initial-scale=1">',
        '<title>', h($r['file']), '</title>',
        '<link rel="stylesheet" href="', h(asset('vendor/roboto/roboto.css')), '">',
        '<link rel="stylesheet" href="', h(asset('stampa.css')), '"></head><body>';

    echo '<div class="comandi"><span class="comandi-titolo">', h($r['titolo']), '</span>',
        '<button type="button" onclick="window.print()">Stampa / Salva PDF</button>',
        '<button type="button" class="secondario" onclick="window.close()">Chiudi</button></div>';

    echo '<div class="foglio"><table><colgroup>';
    foreach ($larg as $p) {
        echo '<col style="width:', round($p / $tot * 100, 2), '%">';
    }
    echo '</colgroup><thead><tr><th colspan="', $n, '" class="intestazione">',
        '<div class="titolo">', h($r['titolo']), '</div>';
    foreach ($r['intestazione'] ?? [] as $riga) {
        echo '<div class="riga-int">', h($riga), '</div>';
    }
    echo '</th></tr><tr class="titoli">';
    foreach ($colonne as $c) {
        echo '<th', !empty($c['num']) ? ' class="num"' : '', '>', h(mb_strtoupper($c['titolo'])), '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ($r['righe'] as $riga) {
        $cls = isset($r['classe_riga']) ? (string)$r['classe_riga']($riga) : '';
        echo '<tr', $cls !== '' ? ' class="' . h($cls) . '"' : '', '>';
        foreach ($colonne as $c) {
            $f = $c['stampa'] ?? $c['testo'];
            echo '<td', !empty($c['num']) ? ' class="num"' : '', '>', nl2br(h((string)$f($riga))), '</td>';
        }
        echo '</tr>';
    }
    if (!$r['righe']) {
        echo '<tr><td colspan="', $n, '">Nessun dato.</td></tr>';
    }
    echo '</tbody></table>';
    if (!empty($r['pie'])) {
        echo '<div class="pie">';
        foreach ($r['pie'] as $p) {
            echo '<div>', h($p), '</div>';
        }
        echo '</div>';
    }
    echo '</div></body></html>';
    exit;
}

/** Nome file per CSV/PDF: minuscolo, senza spazi ne' apostrofi. */
function nome_file(string $titolo): string
{
    $t = preg_replace('/[^a-z0-9]+/', '_', minuscolo($titolo));
    return trim((string)$t, '_') . '_' . prefisso();
}

/** Intestazione standard: societa' ed esercizio, periodo, data di stampa. */
function intestazione_report($dal = false, $al = false, array $altre = []): array
{
    $righe = [($_SESSION['societa'] ?? '') . ' - esercizio ' . anno_corrente()];
    if ($dal !== false) {
        $righe[] = 'Periodo: ' . ($dal ? fmt_data($dal) : 'inizio') . ' - ' . ($al ? fmt_data($al) : 'fine');
    }
    foreach ($altre as $a) {
        $righe[] = $a;
    }
    $righe[] = 'Stampato il ' . oggi();
    return $righe;
}
