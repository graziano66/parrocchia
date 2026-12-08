<?php
/**
 * Riepilogo schede (riepilogo_schede_page.dart). All'apertura propone la
 * scelta del tipo di riepilogo; ogni riepilogo e' una sola query aggregata
 * (riepilogo.perConto / riepilogo.perContoECapitolo), qui si costruiscono
 * solo righe, sottototali e separatori.
 */

declare(strict_types=1);

const TIPI_RIEPILOGO = [
    'Schede normali',
    'Schede diviso per centri di costo',
    'Riepilogo centri di costo',
    'Rendiconto bilancio Curia',
    'Rendiconto Informatore Parrocchiale',
    'Rendiconto Opere Caritative',
];

// --- conti con significato particolare (core/conti_speciali.dart) -------------

/**
 * Prefissi dei conti patrimoniali: riporti (000), cassa (A02), banca (A03),
 * titoli (A04). Il loro saldo si legge DARE - AVERE e sono esclusi dai
 * totali generali.
 */
const PREFISSI_PATRIMONIALI = ['000', 'A02', 'A03', 'A04'];

function conto_patrimoniale(string $conto): bool
{
    foreach (PREFISSI_PATRIMONIALI as $p) {
        if (strpos($conto, $p) === 0) {
            return true;
        }
    }
    return false;
}

/**
 * Esclusione di un conto da un rendiconto scrivendo un codice nelle NOTE
 * ("NO CURIA", "NO INFORMATORE"): si ignorano maiuscole, spazi, trattini e
 * underscore.
 */
function normalizza_nota(string $s): string
{
    return (string)preg_replace('/[\s\-_]+/u', '', mb_strtoupper($s));
}

function conto_escluso(string $note, string $codice): bool
{
    return strpos(normalizza_nota($note), normalizza_nota($codice)) !== false;
}

/** Sezione "Attivita Caritative" del rendiconto Opere Caritative. */
const VOCI_ATTIVITA_CARITATIVE = [
    ['R01.13.01', 'C01.11.01', 'Erogazioni Caritative a Missioni'],
    ['R01.12.01', 'C01.10.01', 'Erogazioni Caritative Solidarieta'],
    ['R01.12.02', 'C01.10.04', 'Erogazioni Caritative Emergenze'],
    ['R01.12.03', 'C01.10.02', 'Centro di ascolto'],
    // Nessun conto di entrata: la voce raccoglie solo le spese accessorie.
    ['', 'C01.10.05', 'Erogazioni Caritative Spese Accessorie'],
    ['R01.07.02', 'C01.10.03', 'Fondo San Giuseppe'],
];

/** Sezione "Partite di giro": giornate e raccolte girate alla Curia. */
const VOCI_PARTITE_DI_GIRO = [
    ['RAC02.01', 'RAC01.01', 'Carita del Papa'],
    ['RAC02.02', 'RAC01.02', 'Missioni'],
    ['RAC02.03', 'RAC01.03', 'Terra Santa'],
    ['RAC02.04', 'RAC01.04', 'Migrazioni'],
    ['RAC02.05', 'RAC01.05', 'Universita del Sacro Cuore'],
    ['RAC02.06', 'RAC01.06', 'Seminario'],
    ['RAC02.07', 'RAC01.07', 'Nuove Chiese'],
    ['RAC02.08', 'RAC01.08', 'Quotidiano cattolico'],
    ['RAC02.09', 'RAC01.09', 'Azione Cattolica'],
    ['RAC02.10', 'RAC01.10', 'Aiuto Fraterno'],
    ['RAC02.11', 'RAC01.11', 'Altre giornate e iniziative'],
    ['RAC02.12', 'RAC01.12', 'Caritas'],
    ['RAC02.13', 'RAC01.13', 'Campagna Quaresimale'],
];

// --- costruzione delle righe -----------------------------------------------------

function riga_dati(string $conto, float $dare, float $avere, float $saldo): array
{
    return ['conto' => $conto, 'dare' => $dare, 'avere' => $avere, 'saldo' => $saldo, 'int' => false];
}

/** Titolo di un gruppo (conto o centro di costo) o separatore vuoto. */
function riga_intestazione(string $testo = ''): array
{
    return ['conto' => $testo, 'dare' => 0.0, 'avere' => 0.0, 'saldo' => 0.0, 'int' => true];
}

/** Saldo: i patrimoniali si leggono al contrario rispetto agli economici. */
function saldo_conto(string $conto, float $dare, float $avere): float
{
    return conto_patrimoniale($conto) ? $dare - $avere : $avere - $dare;
}

/**
 * Tipo 0 - Schede normali; tipi 3 e 4 - rendiconti Curia / Informatore,
 * uguali ma senza i conti esclusi dalle NOTE (che non entrano neanche nel
 * totale generale).
 */
function schede_normali(array $totali, $escludi = null): array
{
    $righe = [];
    $dareGen = $avereGen = 0.0;
    foreach ($totali as $t) {
        $conto = (string)$t['CONTO'];
        if ($escludi !== null && conto_escluso((string)$t['NOTE'], $escludi)) {
            continue;
        }
        $d = (float)$t['TOTDARE'];
        $a = (float)$t['TOTAVERE'];
        if (!conto_patrimoniale($conto)) {
            $dareGen += $d;
            $avereGen += $a;
        }
        if ($d == 0 && $a == 0) {
            continue;
        }
        $righe[] = riga_dati($conto . ' - ' . $t['DESCRIZIONE'], $d, $a, saldo_conto($conto, $d, $a));
    }
    $righe[] = riga_dati('TOTALI GENERALI (SENZA BANCA CASSA TITOLI E RIPORTO)', $dareGen, $avereGen, $avereGen - $dareGen);
    return $righe;
}

/** Tipo 1 - per ogni conto una riga per centro di costo e un TOTALE. */
function schede_per_centro_di_costo(array $totali): array
{
    $righe = [];
    $corrente = null;
    $dareConto = $avereConto = 0.0;
    $chiudi = function () use (&$righe, &$corrente, &$dareConto, &$avereConto) {
        if ($corrente === null) {
            return;
        }
        // Il saldo del totale segue la regola delle righe che somma.
        $righe[] = riga_dati('TOTALE', $dareConto, $avereConto, saldo_conto($corrente, $dareConto, $avereConto));
        $righe[] = riga_intestazione();
        $dareConto = $avereConto = 0.0;
    };
    foreach ($totali as $t) {
        $d = (float)$t['TOTDARE'];
        $a = (float)$t['TOTAVERE'];
        if ($d == 0 && $a == 0) {
            continue;
        }
        $conto = (string)$t['CONTO'];
        if ($conto !== $corrente) {
            $chiudi();
            $corrente = $conto;
            $righe[] = riga_intestazione($conto . ' - ' . $t['CONTODESC']);
        }
        $righe[] = riga_dati((string)$t['CAPDESC'], $d, $a, saldo_conto($conto, $d, $a));
        $dareConto += $d;
        $avereConto += $a;
    }
    $chiudi();
    return $righe;
}

/** Tipo 2 - per ogni centro di costo una riga per conto e il totale economico. */
function riepilogo_centri_di_costo(array $totali): array
{
    // La query arriva ordinata per conto; qui serve per centro di costo.
    $ordinati = array_values($totali);
    usort($ordinati, function ($x, $y) {
        $c = (int)$x['IDCAPITOLO'] <=> (int)$y['IDCAPITOLO'];
        return $c !== 0 ? $c : strcmp((string)$x['CONTO'], (string)$y['CONTO']);
    });

    $righe = [];
    $corrente = null;
    $dareGen = $avereGen = 0.0;
    $chiudi = function () use (&$righe, &$corrente, &$dareGen, &$avereGen) {
        if ($corrente === null) {
            return;
        }
        if ($dareGen != 0 || $avereGen != 0) {
            $righe[] = riga_dati('TOTALE SENZA CONTI NUMERICI', $dareGen, $avereGen, $avereGen - $dareGen);
            $righe[] = riga_intestazione();
        }
        $dareGen = $avereGen = 0.0;
    };
    foreach ($ordinati as $t) {
        $d = (float)$t['TOTDARE'];
        $a = (float)$t['TOTAVERE'];
        if ($d == 0 && $a == 0) {
            continue;
        }
        $cap = (int)$t['IDCAPITOLO'];
        if ($cap !== $corrente) {
            $chiudi();
            $corrente = $cap;
            $righe[] = riga_intestazione($cap . ' - ' . $t['CAPDESC']);
        }
        $conto = (string)$t['CONTO'];
        if (!conto_patrimoniale($conto)) {
            $dareGen += $d;
            $avereGen += $a;
        }
        $righe[] = riga_dati($conto . ' - ' . $t['CONTODESC'], $d, $a, saldo_conto($conto, $d, $a));
    }
    $chiudi();
    return $righe;
}

/** Tipo 5 - Rendiconto Opere Caritative: due sezioni su coppie di conti. */
function opere_caritative(array $totali): array
{
    $per = [];
    foreach ($totali as $t) {
        $per[(string)$t['CONTO']] = $t;
    }
    $importo = function (string $conto, string $campo) use ($per): float {
        return $conto !== '' && isset($per[$conto]) ? (float)$per[$conto][$campo] : 0.0;
    };
    $righe = [];
    $sezione = function (array $voci) use (&$righe, $importo): array {
        $dareS = $avereS = 0.0;
        foreach ($voci as [$entrata, $uscita, $descrizione]) {
            $d = $importo($entrata, 'TOTDARE') + $importo($uscita, 'TOTDARE');
            $a = $importo($entrata, 'TOTAVERE') + $importo($uscita, 'TOTAVERE');
            $dareS += $d;
            $avereS += $a;
            $righe[] = riga_dati('   ' . $descrizione, $d, $a, $a - $d);
        }
        return [$dareS, $avereS];
    };

    $righe[] = riga_intestazione('Attivita Caritative');
    [$dC, $aC] = $sezione(VOCI_ATTIVITA_CARITATIVE);
    $righe[] = riga_dati('Totale Attivita Caritative', $dC, $aC, $aC - $dC);
    $righe[] = riga_intestazione();

    // Ogni sezione ha i suoi totali (prima "Saldo Partite di giro"
    // comprendeva anche le attivita' caritative).
    $righe[] = riga_intestazione('Partite di giro');
    [$dP, $aP] = $sezione(VOCI_PARTITE_DI_GIRO);
    $righe[] = riga_dati('Saldo Partite di giro', $dP, $aP, $aP - $dP);
    $righe[] = riga_intestazione();

    $righe[] = riga_dati('Saldo Generale', $dC + $dP, $aC + $aP, ($aC + $aP) - ($dC + $dP));
    return $righe;
}

function costruisci_riepilogo(int $tipo, $dal, $al): array
{
    $periodo = ['dal' => $dal, 'al' => $al];
    switch ($tipo) {
        case 0:
            return schede_normali(azione('riepilogo.perConto', $periodo));
        case 1:
            return schede_per_centro_di_costo(azione('riepilogo.perContoECapitolo', $periodo));
        case 2:
            return riepilogo_centri_di_costo(azione('riepilogo.perContoECapitolo', $periodo));
        case 3:
            return schede_normali(azione('riepilogo.perConto', $periodo), 'NO CURIA');
        case 4:
            return schede_normali(azione('riepilogo.perConto', $periodo), 'NO INFORMATORE');
        case 5:
            return opere_caritative(azione('riepilogo.perConto', $periodo));
    }
    return [];
}

// ---------------------------------------------------------------------------

$tipo = isset($_GET['tipo']) && ctype_digit((string)$_GET['tipo']) ? (int)$_GET['tipo'] : null;
if ($tipo !== null && !isset(TIPI_RIEPILOGO[$tipo])) {
    $tipo = null;
}

if ($tipo === null) {
    // --- scelta del tipo di riepilogo -----------------------------------------
    pagina_inizio('Riepilogo schede', 'riepilogo');
    echo barra('Riepilogo schede', ''),
        '<div class="pagina-testo"><h6 class="tenue">Scegli il tipo di riepilogo da visualizzare</h6>',
        '<button type="button" class="border" data-apri="dlg-tipi"><i>summarize</i><span>Scegli riepilogo</span></button></div>',
        '<dialog id="dlg-tipi" class="dlg dlg-stretto" data-apri-subito><h6>Riepilogo schede</h6><div class="lista-scelta">';
    foreach (TIPI_RIEPILOGO as $i => $t) {
        echo '<a class="voce-lista" href="', h(url('riepilogo', ['tipo' => $i])), '"><span class="voce-titolo">', h($t), '</span></a>';
    }
    echo '</div><div class="dlg-azioni"><button type="button" class="testo" data-chiudi>Annulla</button></div></dialog>';
    pagina_fine();
    return;
}

$titolo = TIPI_RIEPILOGO[$tipo];
$dal = data_get('dal', data_inizio());
$al = data_get('al', data_fine());

$errore = null;
$righe = [];
try {
    $righe = costruisci_riepilogo($tipo, $dal, $al);
} catch (Throwable $e) {
    controlla_sessione_scaduta($e);
    $errore = messaggio_errore($e);
}

$importoSe = function (string $campo) {
    return function ($r) use ($campo) {
        return $r['int'] || abs($r[$campo]) < 0.005 ? '' : fmt_importo($r[$campo]);
    };
};
$colonne = [
    colonna('Data', function ($r) use ($al) {
        return $r['int'] ? '' : fmt_data($al);
    }, ['larghezza' => '100px']),
    colonna('Conto', function ($r) {
        return $r['conto'];
    }, ['classe' => function ($r) {
        return $r['int'] ? 'grassetto testo-pre' : 'testo-pre';
    }]),
    colonna('Dare', $importoSe('dare'), ['num' => true, 'larghezza' => '130px']),
    colonna('Avere', $importoSe('avere'), ['num' => true, 'larghezza' => '130px']),
    colonna('Saldo', function ($r) {
        return $r['int'] ? '' : fmt_importo($r['saldo']);
    }, ['num' => true, 'larghezza' => '130px', 'classe' => function ($r) {
        return 'grassetto ' . ($r['saldo'] < 0 ? 'neg' : 'pos');
    }]),
];

$formato = (string)($_GET['formato'] ?? '');
if ($formato !== '' && $errore === null) {
    $file = nome_file($titolo);
    if ($formato === 'csv') {
        report_csv($file, $colonne, $righe);
    }
    report_stampa([
        'titolo' => $titolo,
        'file' => $file,
        'intestazione' => intestazione_report($dal, $al),
        'colonne' => $colonne,
        'righe' => $righe,
        'pesi' => [1.2, 4.6, 1.4, 1.4, 1.4],
        'classe_riga' => function ($r) {
            return $r['int'] ? 'grassetto' : '';
        },
    ]);
}

pagina_inizio($titolo, 'riepilogo');

$azioni = '<form method="get" class="form-inline"><input type="hidden" name="p" value="riepilogo">'
    . '<input type="hidden" name="tipo" value="' . $tipo . '">'
    . campo_data('dal', 'Dal', $dal, ['data-invia-subito' => true], 'f-data')
    . campo_data('al', 'Al', $al, ['data-invia-subito' => true], 'f-data') . '</form>'
    . '<a class="button circle transparent" href="' . h(url('riepilogo')) . '" title="Scegli un altro riepilogo"><i>swap_horiz</i></a>'
    . pulsanti_esporta($errore === null && $righe !== []);

echo barra($titolo, 'Dal ' . fmt_data($dal) . ' al ' . fmt_data($al), $azioni);

if ($errore !== null) {
    echo '<div class="pagina-testo">', avviso_errore($errore), '</div>';
} else {
    echo riquadro(tabella($colonne, $righe, [
        'id' => 'tab-riepilogo',
        'ordinabile' => false,
        'min' => 700,
        'vuoto' => 'Nessun dato nel periodo',
    ]));
}
pagina_fine();
