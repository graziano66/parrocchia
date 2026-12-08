<?php
/** Bilancio (bilancio_page.dart): per centro di costo, per conto, controlli. */

declare(strict_types=1);

$anno = anno_corrente();
$dal = data_get('dal', "$anno-01-01");
$al = data_get('al', "$anno-12-31");
$scheda = (int)($_GET['scheda'] ?? 0);
if ($scheda < 0 || $scheda > 2) {
    $scheda = 0;
}

$errore = null;
$capitoli = $conti = $anomalie = [];
try {
    $capitoli = azione('bilancio.perCapitolo', ['dal' => $dal, 'al' => $al]);
    $conti = azione('bilancio.perConto', ['dal' => $dal, 'al' => $al]);
    $anomalie = azione('bilancio.anomalie');
} catch (Throwable $e) {
    controlla_sessione_scaduta($e);
    $errore = messaggio_errore($e);
}

/** Colonne del riepilogo per capitolo / per conto (video e stampa). */
function colonne_bilancio(bool $perCapitolo): array
{
    $codice = $perCapitolo ? 'ID' : 'CONTO';
    return [
        colonna($perCapitolo ? 'ID' : 'Conto', function ($r) use ($codice) {
            return (string)$r[$codice];
        }, ['chiave' => function ($r) use ($codice) {
            return (string)$r[$codice];
        }, 'larghezza' => $perCapitolo ? '70px' : '130px']),
        colonna('Descrizione', function ($r) {
            return (string)$r['DESCRIZIONE'];
        }, ['chiave' => function ($r) {
            return (string)$r['DESCRIZIONE'];
        }]),
        colonna('Mov.', function ($r) {
            return (string)(int)$r['N'];
        }, ['chiave' => function ($r) {
            return (int)$r['N'];
        }, 'num' => true, 'larghezza' => '80px']),
        colonna_importo('Entrate', function ($r) {
            return (float)$r['ENTRATE'];
        }),
        colonna_importo('Uscite', function ($r) {
            return (float)$r['USCITE'];
        }),
        colonna_importo('Saldo', function ($r) {
            return (float)$r['ENTRATE'] - (float)$r['USCITE'];
        }, ['evidenziato' => true, 'colorato' => true]),
    ];
}

function colonne_anomalie(): array
{
    return [
        colonna('N.', function ($r) {
            return (string)$r['ID'];
        }, ['chiave' => function ($r) {
            return (int)$r['ID'];
        }, 'num' => true, 'larghezza' => '70px']),
        colonna('Data', function ($r) {
            return fmt_data($r['DATA']);
        }, ['chiave' => function ($r) {
            return (string)$r['DATA'];
        }, 'larghezza' => '110px']),
        colonna('Descrizione', function ($r) {
            return (string)$r['DESCRIZIONE'];
        }, ['chiave' => function ($r) {
            return (string)$r['DESCRIZIONE'];
        }]),
        colonna_importo('Importo', function ($r) {
            return (float)$r['IMPORTO'];
        }, ['larghezza' => '120px']),
        colonna('Problema', function ($r) {
            return (string)$r['PROBLEMA'];
        }, ['chiave' => function ($r) {
            return (string)$r['PROBLEMA'];
        }, 'larghezza' => '25%', 'classe' => function () {
            return 'testo-errore';
        }]),
    ];
}

[$ord, $dir] = ordinamento_get(0, 'asc');
$colonne = $scheda === 2 ? colonne_anomalie() : colonne_bilancio($scheda === 0);
$righe = [$capitoli, $conti, $anomalie][$scheda];

$somma = function (array $righe, string $campo): float {
    return array_sum(array_map(function ($r) use ($campo) {
        return (float)$r[$campo];
    }, $righe));
};

$formato = (string)($_GET['formato'] ?? '');
if ($formato !== '' && $errore === null) {
    $ordinate = ordina_righe($righe, $colonne, $ord, $dir);
    $file = ['bilancio_centri_di_costo_', 'bilancio_conti_', 'controlli_'][$scheda] . prefisso();
    if ($formato === 'csv') {
        report_csv($file, $colonne, $ordinate);
    }
    if ($scheda === 2) {
        $pie = [count($ordinate) . ' anomalie rilevate'];
    } else {
        $e = $somma($ordinate, 'ENTRATE');
        $u = $somma($ordinate, 'USCITE');
        $pie = ['TOTALI - entrate ' . fmt_importo($e) . ' - uscite ' . fmt_importo($u)
            . ' - avanzo/disavanzo ' . fmt_importo($e - $u) . ' EUR'];
    }
    report_stampa([
        'titolo' => ['Bilancio per centro di costo', 'Bilancio per conto', 'Controlli sui movimenti'][$scheda],
        'file' => $file,
        'intestazione' => intestazione_report($dal, $al),
        'colonne' => $colonne,
        'righe' => $ordinate,
        'pie' => $pie,
    ]);
}

pagina_inizio('Bilancio', 'bilancio');

$entrate = $somma($capitoli, 'ENTRATE');
$uscite = $somma($capitoli, 'USCITE');

$azioni = '<form method="get" class="form-inline"><input type="hidden" name="p" value="bilancio">'
    . '<input type="hidden" name="scheda" value="' . $scheda . '">'
    . campo_data('dal', 'Dal', $dal, ['data-invia-subito' => true], 'f-data')
    . campo_data('al', 'Al', $al, ['data-invia-subito' => true], 'f-data') . '</form>'
    . pulsante_aggiorna()
    . pulsanti_esporta($errore === null && $righe !== []);

echo barra(
    'Bilancio esercizio ' . $anno,
    'Entrate ' . fmt_importo($entrate) . ' - Uscite ' . fmt_importo($uscite) . ' - Saldo ' . fmt_importo($entrate - $uscite) . ' EUR',
    $azioni
);

$schede = ['Per centro di costo', 'Per conto', 'Controlli (' . count($anomalie) . ')'];
echo '<div class="tabs left-align schede">';
foreach ($schede as $i => $t) {
    echo '<a', $i === $scheda ? ' class="active"' : '', ' href="',
        h(url_con(['scheda' => $i, 'ord' => null, 'dir' => null, 'formato' => null])), '">', h($t), '</a>';
}
echo '</div>';

if ($errore !== null) {
    echo '<div class="pagina-testo">', avviso_errore($errore), '</div>';
} elseif ($scheda === 2 && !$anomalie) {
    echo '<div class="vuoto-centro"><i class="icona-grande pos">verified</i>',
        '<div>Nessuna anomalia rilevata nei movimenti.</div></div>';
} else {
    echo riquadro(tabella($colonne, $righe, [
        'id' => 'tab-bilancio',
        'ord' => $ord,
        'dir' => $dir,
        'min' => $scheda === 2 ? 900 : 860,
        'vuoto' => 'Nessun dato nel periodo',
    ]));
    if ($scheda !== 2) {
        $e = $somma($righe, 'ENTRATE');
        $u = $somma($righe, 'USCITE');
        echo '<div class="totali"><span class="totali-titolo">TOTALI</span>',
            totale_box('Entrate', $e, 'pos'),
            totale_box('Uscite', $u, 'neg'),
            totale_box('Avanzo/Disavanzo', $e - $u, $e - $u < 0 ? 'neg' : 'pos'),
            '</div>';
    }
}

pagina_fine();
