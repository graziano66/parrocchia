<?php
/** Saldi cassa e banche (saldi_page.dart). */

declare(strict_types=1);

gestisci_post([
    'aggiungi' => function () {
        azione('saldi.inserisci', ['conto' => post_obbligatorio('conto', 'Scegliere un conto.'), 'note' => '.']);
        return 'Conto aggiunto ai saldi.';
    },
    'elimina' => function () {
        azione('saldi.elimina', ['id' => (int)($_POST['id'] ?? 0)]);
        return 'Conto tolto dai saldi.';
    },
]);

// Saldo alla fine del periodo della barra laterale (31/12 con "Anno
// intero", fine mese con un mese scelto); modificabile da "Saldo al".
$al = data_get('al', data_fine());

// --- estratto conto (frammento caricato nel dialogo) ---------------------------
if (isset($_GET['mastrino'])) {
    header('Content-Type: text/html; charset=utf-8');
    try {
        $movimenti = azione('saldi.mastrino', ['conto' => (string)$_GET['mastrino'], 'al' => $al]);
    } catch (Throwable $e) {
        echo avviso_errore(messaggio_errore($e));
        exit;
    }
    if (!$movimenti) {
        echo '<p class="vuoto-centro">Nessun movimento su questo conto.</p>';
        exit;
    }
    echo '<table class="dati mastrino"><thead><tr><th style="width:100px">Data</th><th>Descrizione</th>',
        '<th class="num" style="width:110px">Dare</th><th class="num" style="width:110px">Avere</th>',
        '<th class="num" style="width:120px">Progressivo</th></tr></thead><tbody>';
    $progressivo = 0.0;
    foreach ($movimenti as $m) {
        $d = (float)$m['DAREIMP'];
        $a = (float)$m['AVEREIMP'];
        $progressivo += $d - $a;
        echo '<tr><td>', fmt_data($m['DATA']), '</td><td>', h($m['DESCRIZIONE']), '</td>',
            '<td class="num pos">', abs($d) < 0.005 ? '' : fmt_importo($d), '</td>',
            '<td class="num neg">', abs($a) < 0.005 ? '' : fmt_importo($a), '</td>',
            '<td class="num grassetto">', fmt_importo($progressivo), '</td></tr>';
    }
    echo '</tbody></table>';
    exit;
}

// --- dati ------------------------------------------------------------------------
[$ord, $dir] = ordinamento_get(0, 'asc');
$errore = null;
$righe = $conti = [];
try {
    $righe = azione('saldi.elenco', ['al' => $al]);
    // Il piano dei conti serve solo al dialogo "Aggiungi conto".
    $conti = azione('conti.elenco');
} catch (Throwable $e) {
    controlla_sessione_scaduta($e);
    $errore = messaggio_errore($e);
}

$saldo = function ($r) {
    return (float)$r['TOTDARE'] - (float)$r['TOTAVERE'];
};
$colonne = [
    colonna('Conto', function ($r) {
        return (string)$r['CONTO'];
    }, ['chiave' => function ($r) {
        return (string)$r['CONTO'];
    }, 'larghezza' => '130px']),
    colonna('Descrizione', function ($r) {
        return (string)$r['DESCRIZIONE'];
    }, ['chiave' => function ($r) {
        return (string)$r['DESCRIZIONE'];
    }]),
    colonna('Note', function ($r) {
        return (string)$r['NOTE'];
    }, ['chiave' => function ($r) {
        return (string)$r['NOTE'];
    }, 'larghezza' => '22%']),
    colonna_importo('Dare', function ($r) {
        return (float)$r['TOTDARE'];
    }, ['larghezza' => '120px']),
    colonna_importo('Avere', function ($r) {
        return (float)$r['TOTAVERE'];
    }, ['larghezza' => '120px']),
    colonna_importo('Saldo', $saldo, ['evidenziato' => true, 'colorato' => true]),
];

$totDare = array_sum(array_map(function ($r) {
    return (float)$r['TOTDARE'];
}, $righe));
$totAvere = array_sum(array_map(function ($r) {
    return (float)$r['TOTAVERE'];
}, $righe));
$totale = $totDare - $totAvere;

$formato = (string)($_GET['formato'] ?? '');
if ($formato !== '' && $errore === null) {
    $ordinate = ordina_righe($righe, $colonne, $ord, $dir);
    $file = 'saldi_' . prefisso();
    if ($formato === 'csv') {
        report_csv($file, $colonne, $ordinate);
    }
    report_stampa([
        'titolo' => 'Saldi cassa e banche',
        'file' => $file,
        'intestazione' => intestazione_report(false, false, [$al === null ? 'Saldi a tutta la data' : 'Saldi al ' . fmt_data($al)]),
        'colonne' => $colonne,
        'righe' => $ordinate,
        'pie' => [count($righe) . ' conti - dare ' . fmt_importo($totDare) . ' - avere ' . fmt_importo($totAvere)
            . ' - disponibile ' . fmt_importo($totale) . ' EUR'],
    ]);
}

// --- pagina ------------------------------------------------------------------------
pagina_inizio('Saldi cassa e banche', 'saldi');

$azioni = '<form method="get" class="form-inline"><input type="hidden" name="p" value="saldi">'
    . campo_data('al', 'Saldo al', $al, ['data-invia-subito' => true], 'f-data') . '</form>'
    . pulsante_aggiorna()
    . '<button type="button" data-apri="dlg-aggiungi"><i>add</i><span>Aggiungi conto</span></button>'
    . pulsanti_esporta($righe !== []);

echo barra(
    'Saldi cassa e banche',
    count($righe) . ' conti monitorati - totale disponibile ' . fmt_importo($totale) . ' EUR'
        . ($al === null ? '' : ' al ' . fmt_data($al)),
    $azioni
);

if ($errore !== null) {
    echo '<div class="pagina-testo">', avviso_errore($errore), '</div>';
} else {
    echo riquadro(tabella($colonne, $righe, [
        'id' => 'tab-saldi',
        'ord' => $ord,
        'dir' => $dir,
        'min' => 900,
        'vuoto' => "Nessun conto nell'elenco saldi: aggiungine uno.",
        'attr_riga' => function () {
            return ['data-doppio-clic' => 'mastrino'];
        },
        'azioni' => function ($r) use ($al) {
            return pulsante_riga('list_alt', 'Estratto conto', [
                'data-mastrino' => url('saldi', ['mastrino' => $r['CONTO'], 'al' => $al ?? '']),
                'data-titolo' => 'Estratto conto ' . $r['CONTO'] . ' - ' . $r['DESCRIZIONE'],
            ]) . pulsante_elimina(
                "Togliere il conto {$r['CONTO']} dall'elenco dei saldi monitorati?\nI movimenti non vengono toccati.",
                ['id' => (int)$r['ID']],
                'elimina',
                'delete',
                'Togli',
                'Togli'
            );
        },
    ]));
}

// --- dialogo "Aggiungi conto" -----------------------------------------------------
echo '<dialog id="dlg-aggiungi" class="dlg dlg-medio">',
    '<h6>Aggiungi conto ai saldi</h6>',
    '<div class="field small prefix border"><i>search</i>',
    '<input type="search" placeholder="Cerca conto..." autocomplete="off" data-filtra-lista="lista-conti" data-autofocus></div>',
    '<form method="post" class="lista-scelta" id="lista-conti">', csrf_campo(),
    '<input type="hidden" name="azione" value="aggiungi">';
foreach ($conti as $c) {
    if ((int)$c['TIPOCONTO'] === 10) {
        continue;
    }
    echo '<button type="submit" name="conto" value="', h($c['CONTO']), '" class="voce-lista"',
        ' data-cerca="', h(minuscolo($c['CONTO'] . ' ' . $c['DESCRIZIONE'])), '">',
        '<span class="voce-titolo">', h($c['DESCRIZIONE']), '</span>',
        '<span class="voce-sotto">', h($c['CONTO']), '</span></button>';
}
echo '</form><div class="dlg-azioni"><button type="button" class="testo" data-chiudi>Annulla</button></div></dialog>';

// --- dialogo estratto conto --------------------------------------------------------
echo '<dialog id="dlg-mastrino" class="dlg dlg-largo">',
    '<h6 data-titolo>Estratto conto</h6><div class="mastrino-contenuto" data-contenuto></div>',
    '<div class="dlg-azioni"><button type="button" class="testo" data-chiudi>Chiudi</button></div></dialog>';

pagina_fine();
