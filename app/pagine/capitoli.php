<?php
/** Centri di costo (capitoli_page.dart). */

declare(strict_types=1);

gestisci_post([
    'salva' => function () {
        $p = [
            'descrizione' => mb_substr(post_obbligatorio('descrizione', "La descrizione e' obbligatoria."), 0, 120),
            'note' => mb_substr(post_testo('note', '*'), 0, 120),
            // I totali non si toccano dal dialogo: restano quelli del record.
            'entrate' => (float)($_POST['entrate'] ?? 0),
            'uscite' => (float)($_POST['uscite'] ?? 0),
            'saldo' => (float)($_POST['saldo'] ?? 0),
        ];
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            azione('capitoli.aggiorna', $p + ['id' => $id]);
        } else {
            azione('capitoli.inserisci', $p);
        }
        return 'Centro di costo salvato.';
    },
    'elimina' => function () {
        $id = (int)($_POST['id'] ?? 0);
        $usi = (int)azione('capitoli.usatoInMovimenti', ['id' => $id]);
        if ($usi > 0) {
            $nome = (string)($_POST['descrizione'] ?? $id);
            throw new ApiErrore("Impossibile eliminare \"$nome\": $usi movimenti collegati.");
        }
        azione('capitoli.elimina', ['id' => $id]);
        return 'Centro di costo eliminato.';
    },
    // Ricalcolo dei totali denormalizzati sul periodo Dal/Al: e' un'azione
    // esplicita (pulsante o cambio di una delle due date), aprire la pagina
    // non scrive sul database.
    'ricalcola' => function () {
        $dal = valida_data((string)($_POST['dal'] ?? ''));
        $al = valida_data((string)($_POST['al'] ?? ''));
        $n = (int)azione('bilancio.aggiornaTotaliCapitoli', ['dal' => $dal, 'al' => $al]);
        $periodo = $dal === null && $al === null
            ? 'su tutti i movimenti'
            : 'dal ' . ($dal === null ? 'inizio' : fmt_data($dal)) . ' al ' . ($al === null ? 'fine' : fmt_data($al));
        return [
            'messaggio' => "Totali ricalcolati per $n centri di costo ($periodo).",
            'vai' => url('capitoli', ['dal' => $dal ?? '', 'al' => $al ?? '']),
        ];
    },
]);

$dal = data_get('dal', data_inizio());
$al = data_get('al', data_fine());
[$ord, $dir] = ordinamento_get(0, 'asc');

$errore = null;
$righe = [];
try {
    $righe = azione('capitoli.elenco');
} catch (Throwable $e) {
    controlla_sessione_scaduta($e);
    $errore = messaggio_errore($e);
}
$tabella = prefisso() . 'capitoli';

$colonne = [
    colonna('ID', function ($c) {
        return (string)$c['ID'];
    }, ['chiave' => function ($c) {
        return (int)$c['ID'];
    }, 'num' => true, 'larghezza' => '70px']),
    colonna('Descrizione', function ($c) {
        return (string)$c['DESCRIZIONE'];
    }, ['chiave' => function ($c) {
        return (string)$c['DESCRIZIONE'];
    }]),
    colonna('Note', function ($c) {
        return (string)$c['NOTE'];
    }, ['chiave' => function ($c) {
        return (string)$c['NOTE'];
    }, 'larghezza' => '25%']),
    colonna_importo('Entrate', function ($c) {
        return (float)$c['ENTRATE'];
    }, ['larghezza' => '120px']),
    colonna_importo('Uscite', function ($c) {
        return (float)$c['USCITE'];
    }, ['larghezza' => '120px']),
    colonna_importo('Saldo', function ($c) {
        return (float)$c['SALDO'];
    }, ['larghezza' => '120px', 'evidenziato' => true, 'colorato' => true]),
];

$formato = (string)($_GET['formato'] ?? '');
if ($formato !== '' && $errore === null) {
    $ordinate = ordina_righe($righe, $colonne, $ord, $dir);
    $file = 'centri_di_costo_' . prefisso();
    if ($formato === 'csv') {
        report_csv($file, $colonne, $ordinate);
    }
    $e = array_sum(array_column($ordinate, 'ENTRATE'));
    $u = array_sum(array_column($ordinate, 'USCITE'));
    report_stampa([
        'titolo' => 'Centri di costo',
        'file' => $file,
        'intestazione' => intestazione_report(false, false, ["Tabella $tabella"]),
        'colonne' => $colonne,
        'righe' => $ordinate,
        'pie' => [count($ordinate) . ' centri di costo - entrate ' . fmt_importo($e) . ' - uscite ' . fmt_importo($u)
            . ' - saldo ' . fmt_importo($e - $u) . ' EUR'],
    ]);
}

pagina_inizio('Centri di costo', 'capitoli');

$azioni = '<form method="post" class="form-inline" id="form-ricalcola">' . csrf_campo()
    . '<input type="hidden" name="azione" value="ricalcola">'
    . campo_data('dal', 'Dal', $dal, ['data-invia-subito' => true], 'f-data')
    . campo_data('al', 'Al', $al, ['data-invia-subito' => true], 'f-data') . '</form>'
    . pulsante_aggiorna()
    . '<button type="button" data-apri="dlg-capitolo" data-modo="nuovo"><i>add</i><span>Nuovo centro di costo</span></button>'
    . '<button type="submit" form="form-ricalcola" class="border"><i>calculate</i><span>Ricalcola totali</span></button>'
    . pulsanti_esporta($righe !== []);

echo barra('Centri di costo', count($righe) . " centri di costo (tabella $tabella)", $azioni);

if ($errore !== null) {
    echo '<div class="pagina-testo">', avviso_errore($errore), '</div>';
} else {
    echo riquadro(tabella($colonne, $righe, [
        'id' => 'tab-capitoli',
        'ord' => $ord,
        'dir' => $dir,
        'min' => 850,
        'vuoto' => 'Nessun centro di costo',
        'attr_riga' => function ($c) {
            return [
                'data-riga' => json_encode([
                    'id' => (int)$c['ID'],
                    'descrizione' => (string)$c['DESCRIZIONE'],
                    'note' => (string)$c['NOTE'],
                    'entrate' => (string)(float)$c['ENTRATE'],
                    'uscite' => (string)(float)$c['USCITE'],
                    'saldo' => (string)(float)$c['SALDO'],
                    '_titolo' => 'Modifica centro di costo',
                ], JSON_UNESCAPED_UNICODE),
                'data-doppio-clic' => 'modifica',
            ];
        },
        'azioni' => function ($c) {
            return pulsante_riga('edit', 'Modifica', ['data-apri' => 'dlg-capitolo', 'data-modo' => 'modifica'])
                . pulsante_elimina(
                    'Eliminare il centro di costo "' . $c['DESCRIZIONE'] . '"?',
                    ['id' => (int)$c['ID'], 'descrizione' => (string)$c['DESCRIZIONE']]
                );
        },
    ]));
}

echo '<dialog id="dlg-capitolo" class="dlg dlg-medio" data-titolo-nuovo="Nuovo centro di costo">',
    '<form method="post" novalidate data-valida>', csrf_campo(),
    '<input type="hidden" name="azione" value="salva">',
    '<input type="hidden" name="id" value="0">',
    '<input type="hidden" name="entrate" value="0"><input type="hidden" name="uscite" value="0">',
    '<input type="hidden" name="saldo" value="0">',
    '<h6 data-titolo>Nuovo centro di costo</h6>',
    campo_testo('descrizione', 'Descrizione', '', ['maxlength' => '120', 'required' => true, 'data-messaggio' => "La descrizione e' obbligatoria"]),
    campo_testo('note', 'Note', '*', ['maxlength' => '120']),
    '<div class="dlg-azioni"><button type="button" class="testo" data-chiudi>Annulla</button>',
    '<button type="submit">Salva</button></div></form></dialog>';

pagina_fine();
