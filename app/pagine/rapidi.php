<?php
/**
 * Movimenti rapidi: le voci a destra nel dialogo della prima nota, che
 * impostano con un clic i conti DARE e AVERE. Valgono per la societa'
 * attiva (in tutti gli esercizi).
 */

declare(strict_types=1);

gestisci_post([
    'salva' => function () {
        $ordine = trim((string)($_POST['ordine'] ?? ''));
        if ($ordine !== '' && !preg_match('/^\d{1,6}$/', $ordine)) {
            throw new ApiErrore("L'ordine deve essere un numero intero.");
        }
        $p = [
            'etichetta' => post_obbligatorio('etichetta', "L'etichetta e' obbligatoria."),
            'dare' => trim((string)($_POST['dare'] ?? '')),
            'avere' => trim((string)($_POST['avere'] ?? '')),
            'ordine' => $ordine === '' ? null : (int)$ordine,
        ];
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            azione('movimentiRapidi.aggiorna', $p + ['id' => $id]);
        } else {
            azione('movimentiRapidi.inserisci', $p);
        }
        return 'Movimento rapido salvato.';
    },
    'elimina' => function () {
        azione('movimentiRapidi.elimina', ['id' => (int)($_POST['id'] ?? 0)]);
        return 'Movimento rapido eliminato.';
    },
]);

[$ord, $dir] = ordinamento_get(0, 'asc');

$errore = null;
$righe = $conti = [];
$maxEtichetta = 60;
try {
    $righe = azione('movimentiRapidi.elenco');
    $maxEtichetta = (int)azione('movimentiRapidi.lunghezzaEtichetta');
    $conti = azione('conti.elenco');
} catch (Throwable $e) {
    controlla_sessione_scaduta($e);
    $errore = messaggio_errore($e);
}

// Descrizione dei conti per la tabella (anche quelli non visibili).
$descrConto = [];
foreach ($conti as $c) {
    $descrConto[(string)$c['CONTO']] = (string)$c['DESCRIZIONE'];
}
$testoConto = function (string $codice) use ($descrConto): string {
    return isset($descrConto[$codice]) ? $codice . '  ' . $descrConto[$codice] : $codice . '  (conto non presente nel ' . anno_corrente() . ')';
};

$colonne = [
    colonna('Ordine', function ($r) {
        return (string)(int)$r['ORDINE'];
    }, ['chiave' => function ($r) {
        return (int)$r['ORDINE'] * 100000 + (int)$r['ID'];
    }, 'num' => true, 'larghezza' => '80px']),
    colonna('Etichetta', function ($r) {
        return (string)$r['ETICHETTA'];
    }, ['chiave' => function ($r) {
        return (string)$r['ETICHETTA'];
    }]),
    colonna('DARE', function ($r) use ($testoConto) {
        return $testoConto((string)$r['DARE']);
    }, ['chiave' => function ($r) {
        return (string)$r['DARE'];
    }, 'larghezza' => '30%']),
    colonna('AVERE', function ($r) use ($testoConto) {
        return $testoConto((string)$r['AVERE']);
    }, ['chiave' => function ($r) {
        return (string)$r['AVERE'];
    }, 'larghezza' => '30%']),
];

pagina_inizio('Movimenti rapidi', 'rapidi');

$azioni = pulsante_aggiorna()
    . '<button type="button" data-apri="dlg-rapido" data-modo="nuovo"><i>add</i><span>Nuovo movimento rapido</span></button>';

echo barra('Movimenti rapidi', count($righe) . " voci per la societa' attiva (prima nota, a destra nel dialogo)", $errore === null ? $azioni : '');

if ($errore !== null) {
    echo '<div class="pagina-testo">', avviso_errore($errore), '</div>';
} else {
    echo riquadro(tabella($colonne, $righe, [
        'id' => 'tab-rapidi',
        'ord' => $ord,
        'dir' => $dir,
        'min' => 800,
        'vuoto' => 'Nessun movimento rapido',
        'attr_riga' => function ($r) {
            return [
                'data-riga' => json_encode([
                    'id' => (int)$r['ID'],
                    'etichetta' => (string)$r['ETICHETTA'],
                    'dare' => (string)$r['DARE'],
                    'avere' => (string)$r['AVERE'],
                    'ordine' => (string)(int)$r['ORDINE'],
                    '_titolo' => 'Modifica movimento rapido',
                ], JSON_UNESCAPED_UNICODE),
                'data-doppio-clic' => 'modifica',
            ];
        },
        'azioni' => function ($r) {
            return pulsante_riga('edit', 'Modifica', ['data-apri' => 'dlg-rapido', 'data-modo' => 'modifica'])
                . pulsante_elimina(
                    'Eliminare il movimento rapido "' . $r['ETICHETTA'] . '"?',
                    ['id' => (int)$r['ID']]
                );
        },
    ]));
}

echo '<dialog id="dlg-rapido" class="dlg dlg-medio" data-titolo-nuovo="Nuovo movimento rapido">',
    '<form method="post" novalidate>', csrf_campo(),
    '<input type="hidden" name="azione" value="salva">',
    '<input type="hidden" name="id" value="0">',
    '<h6 data-titolo>Nuovo movimento rapido</h6>',
    '<div class="riga-campi">',
    campo_testo('etichetta', 'Etichetta', '', ['maxlength' => (string)$maxEtichetta], 'largo'),
    campo_testo('ordine', 'Ordine', '', ['class' => 'destra', 'inputmode' => 'numeric', 'maxlength' => '6', 'title' => 'Posizione nella lista (vuoto = in fondo)'], 'stretto'),
    '</div>',
    campo_conto('dare', 'DARE  (conto addebitato)'),
    campo_conto('avere', 'AVERE  (conto accreditato)'),
    '<div class="dlg-errore" data-errore hidden></div>',
    '<div class="dlg-azioni"><button type="button" class="testo" data-chiudi>Annulla</button>',
    '<button type="submit">Salva</button></div></form></dialog>';

// Conti per il campo con ricerca (solo i visibili, come nella prima nota).
$datiConti = [];
foreach ($conti as $c) {
    if ((int)$c['VISIBILE'] === 1 && (int)$c['TIPOCONTO'] !== 10) {
        $datiConti[] = ['c' => (string)$c['CONTO'], 'd' => (string)$c['DESCRIZIONE'], 't' => (int)$c['TIPOCONTO']];
    }
}
echo '<script type="application/json" id="dati-conti">', json_script($datiConti), '</script>';

pagina_fine();
