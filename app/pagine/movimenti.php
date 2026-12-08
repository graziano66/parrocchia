<?php
/** Prima nota (movimenti_page.dart). */

declare(strict_types=1);

// ---------------------------------------------------------------------------
// Salvataggio / eliminazione
// ---------------------------------------------------------------------------

/** Campi del movimento dal POST, validati come nella dialog Flutter. */
function movimento_dal_post(): array
{
    $importo = trim((string)($_POST['importo'] ?? ''));
    if ($importo === '') {
        throw new ApiErrore("Indicare l'importo.");
    }
    if (!importo_valido($importo)) {
        throw new ApiErrore('Importo non valido.');
    }
    if (parse_importo($importo) <= 0) {
        throw new ApiErrore("L'importo deve essere maggiore di zero.");
    }
    // Una data sbagliata non diventa piu' "oggi" in silenzio: il movimento
    // finirebbe in un giorno (o in un esercizio) diverso da quello voluto.
    $data = valida_data((string)($_POST['data'] ?? ''));
    if ($data === null) {
        throw new ApiErrore('Indicare una data valida.');
    }
    if ((int)substr($data, 0, 4) !== anno_corrente()) {
        throw new ApiErrore("La data deve essere dentro l'esercizio " . anno_corrente() . '.');
    }
    $descrizione = post_obbligatorio('descrizione', 'Indicare una descrizione.');
    $dare = trim((string)($_POST['dare'] ?? ''));
    $avere = trim((string)($_POST['avere'] ?? ''));
    if ($dare === '' || $avere === '') {
        throw new ApiErrore('Selezionare sia il conto DARE che il conto AVERE.');
    }
    if ($dare === $avere) {
        throw new ApiErrore('DARE e AVERE non possono coincidere.');
    }
    return [
        'idCapitolo' => (int)($_POST['idCapitolo'] ?? 0),
        'data' => $data,
        'dare' => $dare,
        'avere' => $avere,
        'descrizione' => mb_substr($descrizione, 0, 120),
        'importo' => parse_importo($importo),
        // COMMERCIALE non e' gestito dall'interfaccia: in modifica si
        // conserva il valore del record, per i nuovi movimenti vale 0.
        'commerciale' => (int)($_POST['commerciale'] ?? 0),
    ];
}

/**
 * Data proposta per un nuovo movimento: oggi se cade nell'esercizio aperto,
 * altrimenti il 31/12 (esercizio passato) o il 1/1 (esercizio futuro).
 */
function data_proposta(): string
{
    $anno = anno_corrente();
    $oggi = (int)date('Y');
    if ($oggi === $anno) {
        return date('Y-m-d');
    }
    return sprintf($oggi > $anno ? '%04d-12-31' : '%04d-01-01', $anno);
}

gestisci_post([
    'salva' => function () {
        $m = movimento_dal_post();
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            azione('movimenti.aggiorna', $m + ['id' => $id]);
        } else {
            azione('movimenti.inserisci', $m);
            // Data, centro di costo e conti vengono riproposti nel prossimo
            // "Nuovo movimento" (solo per questo esercizio).
            $_SESSION['ultimo_movimento'] = [
                'prefisso' => prefisso(),
                'data' => $m['data'],
                'idCapitolo' => $m['idCapitolo'],
                'dare' => $m['dare'],
                'avere' => $m['avere'],
            ];
        }
        return 'Movimento salvato.';
    },
    'elimina' => function () {
        azione('movimenti.elimina', ['id' => (int)($_POST['id'] ?? 0)]);
        return 'Movimento eliminato.';
    },
]);

// ---------------------------------------------------------------------------
// Filtri e dati
// ---------------------------------------------------------------------------

$dal = data_get('dal', data_inizio());
$al = data_get('al', data_fine());
$cap = isset($_GET['cap']) && $_GET['cap'] !== '' ? (int)$_GET['cap'] : null;
$conto = trim((string)($_GET['conto'] ?? ''));
$min = importo_opzionale($_GET['min'] ?? '');
$max = importo_opzionale($_GET['max'] ?? '');
$intervalloErrato = $min !== null && $max !== null && $max < $min;
[$ord, $dir] = ordinamento_get(1, 'desc');
$q = (string)($_GET['q'] ?? '');

$errore = null;
$erroreRapidi = null;
$conti = $capitoli = $movimenti = $rapidi = [];
try {
    // Conti con VISIBILE = 1, esclusi i raggruppamenti.
    $conti = azione('conti.elenco', ['soloVisibili' => true]);
    $capitoli = azione('capitoli.elenco');
    $filtro = ['dal' => $dal, 'al' => $al, 'idCapitolo' => $cap, 'conto' => $conto];
    if (!$intervalloErrato) {
        $filtro['importoMin'] = $min;
        $filtro['importoMax'] = $max;
    }
    $movimenti = azione('movimenti.elenco', $filtro);
} catch (Throwable $e) {
    controlla_sessione_scaduta($e);
    $errore = messaggio_errore($e);
}
try {
    $rapidi = azione('movimentiRapidi.elenco');
} catch (Throwable $e) {
    // Senza movimenti rapidi la prima nota si usa lo stesso.
    $erroreRapidi = messaggio_errore($e);
}

// ---------------------------------------------------------------------------
// Colonne (le stesse per video, stampa e CSV, salvo i conti)
// ---------------------------------------------------------------------------

function cella_conto($codice, $descrizione): string
{
    $codice = (string)$codice;
    if ($codice === '') {
        return '<span class="tenue">-</span>';
    }
    return '<span title="' . h("$codice  $descrizione") . '"><b>' . h($codice) . '</b> '
        . '<span class="tenue">' . h($descrizione) . '</span></span>';
}

/** Nel PDF il conto ha la descrizione a capo, sotto il codice. */
function conto_due_righe($codice, $descrizione): string
{
    $c = trim((string)$codice);
    $d = trim((string)$descrizione);
    if ($c === '') {
        return $d;
    }
    return $d === '' ? $c : "$c\n$d";
}

$colonne = [
    colonna('N.', function ($m) {
        return (string)$m['ID'];
    }, ['chiave' => function ($m) {
        return (int)$m['ID'];
    }, 'num' => true, 'larghezza' => '64px']),
    colonna('Data', function ($m) {
        return fmt_data($m['DATA']);
    }, ['chiave' => function ($m) {
        return (string)$m['DATA'];
    }, 'larghezza' => '100px']),
    colonna('Descrizione', function ($m) {
        return (string)$m['DESCRIZIONE'];
    }, ['chiave' => function ($m) {
        return (string)$m['DESCRIZIONE'];
    }]),
    colonna('Centro di costo', function ($m) {
        return (string)$m['CAPITOLO'];
    }, ['chiave' => function ($m) {
        return (string)$m['CAPITOLO'];
    }, 'larghezza' => '18%']),
    colonna('Dare', function ($m) {
        return (string)$m['DARE'];
    }, [
        'chiave' => function ($m) {
            return (string)$m['DARE'];
        },
        'larghezza' => '200px',
        'html' => function ($m) {
            return cella_conto($m['DARE'], $m['DAREDESC']);
        },
        'stampa' => function ($m) {
            return conto_due_righe($m['DARE'], $m['DAREDESC']);
        },
    ]),
    colonna('Avere', function ($m) {
        return (string)$m['AVERE'];
    }, [
        'chiave' => function ($m) {
            return (string)$m['AVERE'];
        },
        'larghezza' => '200px',
        'html' => function ($m) {
            return cella_conto($m['AVERE'], $m['AVEREDESC']);
        },
        'stampa' => function ($m) {
            return conto_due_righe($m['AVERE'], $m['AVEREDESC']);
        },
    ]),
    colonna_importo('Importo', function ($m) {
        return (float)$m['IMPORTO'];
    }, ['larghezza' => '120px', 'evidenziato' => true]),
];

$testoRicerca = function ($m) {
    return implode(' ', [
        $m['DESCRIZIONE'], $m['DARE'], $m['AVERE'], $m['DAREDESC'], $m['AVEREDESC'], $m['CAPITOLO'],
    ]);
};

$descrCapitolo = [];
foreach ($capitoli as $c) {
    $descrCapitolo[(int)$c['ID']] = (string)$c['DESCRIZIONE'];
}

/** Nota nel sottotitolo quando e' attivo un filtro sull'importo. */
function nota_importi($min, $max): string
{
    if ($min === null && $max === null) {
        return '';
    }
    if ($min !== null && $max !== null) {
        return ' - importi da ' . fmt_importo($min) . ' a ' . fmt_importo($max);
    }
    if ($min !== null) {
        return ' - importi da ' . fmt_importo($min);
    }
    return ' - importi fino a ' . fmt_importo($max);
}
$notaImporti = $intervalloErrato ? '' : nota_importi($min, $max);

// ---------------------------------------------------------------------------
// Stampa / CSV: righe visualizzate (filtri + ricerca) nell'ordine a video
// ---------------------------------------------------------------------------

$formato = (string)($_GET['formato'] ?? '');
if ($formato !== '' && $errore === null) {
    $righe = ordina_righe(filtra_testo($movimenti, $q, $testoRicerca), $colonne, $ord, $dir);
    $file = 'prima_nota_' . prefisso();
    if ($formato === 'csv') {
        $contiCsv = [
            colonna('Dare', function ($m) {
                return (string)$m['DARE'];
            }),
            colonna('Descrizione dare', function ($m) {
                return (string)$m['DAREDESC'];
            }),
            colonna('Avere', function ($m) {
                return (string)$m['AVERE'];
            }),
            colonna('Descrizione avere', function ($m) {
                return (string)$m['AVEREDESC'];
            }),
        ];
        report_csv($file, array_merge(array_slice($colonne, 0, 4), $contiCsv, [$colonne[6]]), $righe);
    }
    $filtri = [];
    if ($cap !== null) {
        $filtri[] = 'centro di costo ' . ($descrCapitolo[$cap] ?? $cap);
    }
    if ($conto !== '') {
        $filtri[] = "conto $conto";
    }
    if (!$intervalloErrato && $min !== null) {
        $filtri[] = 'importo da ' . fmt_importo($min);
    }
    if (!$intervalloErrato && $max !== null) {
        $filtri[] = 'importo fino a ' . fmt_importo($max);
    }
    if (trim($q) !== '') {
        $filtri[] = 'ricerca "' . trim($q) . '"';
    }
    $totale = array_sum(array_map(function ($m) {
        return (float)$m['IMPORTO'];
    }, $righe));
    report_stampa([
        'titolo' => 'Prima nota - movimenti contabili',
        'file' => $file,
        'intestazione' => intestazione_report($dal, $al, $filtri ? ['Filtri: ' . implode(' - ', $filtri)] : []),
        'colonne' => $colonne,
        'righe' => $righe,
        // A4 verticale: pesi calibrati per le 7 colonne.
        'pesi' => [0.6, 1.5, 2.4, 1.5, 2.2, 2.2, 1.4],
        'pie' => [count($righe) . ' movimenti - totale ' . fmt_importo($totale) . ' EUR'],
    ]);
}

// ---------------------------------------------------------------------------
// Pagina
// ---------------------------------------------------------------------------

$totale = array_sum(array_map(function ($m) {
    return (float)$m['IMPORTO'];
}, $movimenti));

// Valori proposti per un nuovo movimento (dall'inserimento precedente, solo
// se appartengono a questo esercizio).
$u = $_SESSION['ultimo_movimento'] ?? null;
$ultimo = null;
if (is_array($u) && ($u['prefisso'] ?? '') === prefisso()) {
    $ultimo = $u;
    if (substr((string)$u['data'], 0, 4) !== (string)anno_corrente()) {
        $ultimo['data'] = null;
    }
}

pagina_inizio('Prima nota', 'movimenti');

$azioni = pulsante_aggiorna()
    . '<button type="button" data-apri="dlg-mov" data-modo="nuovo"'
    . ($conti && $capitoli ? '' : ' data-avviso="Prima di registrare movimenti servono centri di costo e conti visibili."')
    . '><i>add</i><span>Nuovo movimento</span></button>'
    . pulsanti_esporta($movimenti !== []);

echo barra(
    'Prima nota',
    count($movimenti) . ' movimenti - totale ' . fmt_importo($totale) . ' EUR' . $notaImporti,
    $azioni,
    [
        'cerca' => ['tabella' => 'tab-mov', 'placeholder' => 'Cerca descrizione o conto'],
        'formato' => '{n} movimenti - totale {tot} EUR' . $notaImporti,
    ]
);

// --- barra dei filtri --------------------------------------------------------
$filtroAttivo = $cap !== null || $conto !== '' || $min !== null || $max !== null
    || $dal !== data_inizio() || $al !== data_fine();
$opzCap = ['' => 'Tutti'] + $descrCapitolo;
$opzConti = ['' => 'Tutti'];
foreach ($conti as $c) {
    $opzConti[(string)$c['CONTO']] = $c['CONTO'] . '  ' . $c['DESCRIZIONE'];
}
echo '<form method="get" class="filtri" data-segue-tabella>',
    '<input type="hidden" name="p" value="movimenti">',
    '<input type="hidden" name="q" value="' . h($q) . '" data-campo-q>',
    '<input type="hidden" name="ord" value="' . $ord . '" data-campo-ord>',
    '<input type="hidden" name="dir" value="' . $dir . '" data-campo-dir>',
    campo_data('dal', 'Dal', $dal, ['data-invia-subito' => true], 'f-data'),
    campo_data('al', 'Al', $al, ['data-invia-subito' => true], 'f-data'),
    campo_select('cap', 'Centro di costo', $opzCap, $cap === null ? '' : $cap, ['data-invia-subito' => true], 'f-cap'),
    campo_select('conto', 'Conto (dare o avere)', $opzConti, $conto, ['data-invia-subito' => true], 'f-conto'),
    campo_testo('min', 'Importo min.', (string)($_GET['min'] ?? ''), ['class' => 'destra', 'inputmode' => 'decimal', 'data-invia-ritardo' => true], 'f-importo'),
    '<div class="field label border f-importo' . ($intervalloErrato ? ' invalid' : '') . '">',
    '<input type="text" name="max" class="destra" inputmode="decimal" placeholder=" " autocomplete="off" data-invia-ritardo value="' . h((string)($_GET['max'] ?? '')) . '">',
    '<label>Importo max.</label>', $intervalloErrato ? '<span class="errore-campo">Minore del minimo</span>' : '', '</div>',
    $filtroAttivo
        ? '<a class="button testo" href="' . h(url('movimenti')) . '"><i>filter_alt_off</i><span>Azzera filtri</span></a>'
        : '<button type="button" class="testo" disabled><i>filter_alt_off</i><span>Azzera filtri</span></button>',
    '</form>';

if ($errore !== null) {
    echo '<div class="pagina-testo">', avviso_errore($errore), '</div>';
} else {
    echo riquadro(tabella($colonne, $movimenti, [
        'id' => 'tab-mov',
        'ord' => $ord,
        'dir' => $dir,
        'min' => 1080,
        'vuoto' => 'Nessun movimento nel periodo selezionato',
        'larghezza_azioni' => '96px',
        'cerca' => $testoRicerca,
        'importo' => function ($m) {
            return (float)$m['IMPORTO'];
        },
        'attr_riga' => function ($m) {
            return [
                'data-riga' => json_encode([
                    'id' => (int)$m['ID'],
                    'idCapitolo' => (int)$m['IDCAPITOLO'],
                    'data' => substr((string)$m['DATA'], 0, 10),
                    'dare' => (string)$m['DARE'],
                    'avere' => (string)$m['AVERE'],
                    'descrizione' => (string)$m['DESCRIZIONE'],
                    'importo' => fmt_importo($m['IMPORTO']),
                    'commerciale' => (int)$m['COMMERCIALE'],
                ], JSON_UNESCAPED_UNICODE),
                'data-doppio-clic' => 'modifica',
            ];
        },
        'azioni' => function ($m) {
            return pulsante_riga('edit', 'Modifica', ['data-apri' => 'dlg-mov', 'data-modo' => 'modifica'])
                . pulsante_elimina(
                    'Eliminare il movimento del ' . fmt_data($m['DATA']) . ' di ' . fmt_importo($m['IMPORTO']) . ' EUR?',
                    ['id' => (int)$m['ID']]
                );
        },
    ]));
}

// ---------------------------------------------------------------------------
// Dialogo inserimento / modifica movimento
// ---------------------------------------------------------------------------

/** Campo conto con ricerca su codice e descrizione. */
function campo_conto(string $nome, string $etichetta): string
{
    return '<div class="field label prefix border combo" data-combo="' . h($nome) . '">'
        . '<i>search</i><input type="text" placeholder=" " autocomplete="off" data-combo-testo>'
        . '<label>' . h($etichetta) . '</label>'
        . '<input type="hidden" name="' . h($nome) . '" data-combo-valore>'
        . '<div class="combo-menu" hidden></div></div>';
}

$opzCapDlg = $descrCapitolo;
echo '<dialog id="dlg-mov" class="dlg dlg-largo" data-movimento>',
    '<form method="post" novalidate>', csrf_campo(),
    '<input type="hidden" name="azione" value="salva">',
    '<input type="hidden" name="id" value="0">',
    '<input type="hidden" name="commerciale" value="0">',
    '<h6 data-titolo>Nuovo movimento</h6>',
    '<div class="mov-corpo"><div class="mov-campi">',
    '<div class="riga-campi">',
    campo_testo('importo', 'Importo (EUR)', '', ['class' => 'destra', 'inputmode' => 'decimal', 'maxlength' => '20'], 'stretto'),
    campo_testo('descrizione', 'Descrizione', '', ['maxlength' => '120'], 'largo'),
    '</div><div class="riga-campi">',
    campo_data('data', 'Data', data_proposta(), [
        'min' => sprintf('%04d-01-01', anno_corrente()),
        'max' => sprintf('%04d-12-31', anno_corrente()),
    ], 'stretto'),
    campo_select('idCapitolo', 'Centro di costo', $opzCapDlg, '', [], 'largo'),
    '</div><div class="riga-campi">',
    campo_conto('dare', 'DARE  (conto addebitato)'),
    campo_conto('avere', 'AVERE  (conto accreditato)'),
    '</div><div class="dlg-errore" data-errore hidden></div>',
    '</div><div class="mov-rapidi"><div class="rapidi-titolo">Movimenti rapidi</div>';
if ($erroreRapidi !== null) {
    echo '<p class="tenue piccolo">', h($erroreRapidi), '</p>';
} elseif (!$rapidi) {
    echo '<p class="tenue piccolo">Nessuna voce configurata.</p>';
}
foreach ($rapidi as $r) {
    echo '<label class="radio rapido"><input type="radio" name="_rapido"',
        ' data-dare="', h($r['DARE']), '" data-avere="', h($r['AVERE']), '">',
        '<span>', h($r['ETICHETTA']), '</span></label>';
}
echo '</div></div>',
    '<div class="dlg-azioni"><button type="button" class="testo" data-annulla>Annulla</button>',
    '<button type="submit">Salva</button></div>',
    '</form></dialog>';

// Conti per il campo con ricerca e valori proposti.
$datiConti = array_map(function ($c) {
    return ['c' => (string)$c['CONTO'], 'd' => (string)$c['DESCRIZIONE'], 't' => (int)$c['TIPOCONTO']];
}, $conti);
echo '<script type="application/json" id="dati-conti">', json_script($datiConti), '</script>',
    '<script type="application/json" id="dati-ultimo">', json_script($ultimo), '</script>',
    '<script type="application/json" id="dati-capitoli">', json_script(array_keys($descrCapitolo)), '</script>';

pagina_fine();
