<?php
/** Piano dei conti (conti_page.dart). */

declare(strict_types=1);

const TIPI_CONTO = [10 => 'Raggruppamento', 1 => 'Entrata', -1 => 'Uscita', 0 => 'Patrimoniale'];

gestisci_post([
    'salva' => function () {
        $tipo = (int)($_POST['tipoConto'] ?? 0);
        if (!isset(TIPI_CONTO[$tipo])) {
            throw new ApiErrore('Tipo conto non valido.');
        }
        $p = [
            'conto' => mb_substr(post_obbligatorio('conto', "Il codice e' obbligatorio."), 0, 20),
            'descrizione' => mb_substr(post_obbligatorio('descrizione', "La descrizione e' obbligatoria."), 0, 120),
            'note' => mb_substr(post_testo('note', '*'), 0, 120),
            'tipoConto' => $tipo,
            'visibile' => !empty($_POST['visibile']) ? 1 : 0,
        ];
        $originale = trim((string)($_POST['codiceOriginale'] ?? ''));
        if ($originale === '') {
            azione('conti.inserisci', $p);
        } else {
            // Se cambia il codice, la ON UPDATE CASCADE aggiorna movimenti e saldi.
            azione('conti.aggiorna', $p + ['codiceOriginale' => $originale]);
        }
        return 'Conto salvato.';
    },
    'elimina' => function () {
        $conto = post_obbligatorio('conto', 'Conto non indicato.');
        $usi = (int)azione('conti.usatoInMovimenti', ['conto' => $conto]);
        if ($usi > 0) {
            throw new ApiErrore("Impossibile eliminare \"$conto\": e' usato in $usi movimenti.");
        }
        azione('conti.elimina', ['conto' => $conto]);
        return 'Conto eliminato.';
    },
]);

// --- filtri e dati -----------------------------------------------------------------
$soloVisibili = !empty($_GET['vis']);
$filtroTipo = isset($_GET['tipo']) && $_GET['tipo'] !== '' && isset(TIPI_CONTO[(int)$_GET['tipo']]) ? (int)$_GET['tipo'] : null;
[$ord, $dir] = ordinamento_get(0, 'asc');
$q = (string)($_GET['q'] ?? '');

$errore = null;
$tutti = [];
try {
    $tutti = azione('conti.elenco');
} catch (Throwable $e) {
    controlla_sessione_scaduta($e);
    $errore = messaggio_errore($e);
}
$conti = array_values(array_filter($tutti, function ($c) use ($soloVisibili, $filtroTipo) {
    if ($soloVisibili && (int)$c['VISIBILE'] !== 1) {
        return false;
    }
    return $filtroTipo === null || (int)$c['TIPOCONTO'] === $filtroTipo;
}));
$tabella = prefisso() . 'conti';

function etichetta_tipo(int $tipo): string
{
    $cls = $tipo === 1 ? 'tipo-entrata' : ($tipo === -1 ? 'tipo-uscita' : ($tipo === 10 ? 'tipo-gruppo' : 'tipo-patrimoniale'));
    return '<span class="etichetta-tipo ' . $cls . '">' . h(TIPI_CONTO[$tipo] ?? (string)$tipo) . '</span>';
}

$colonne = [
    colonna('Conto', function ($c) {
        return (string)$c['CONTO'];
    }, ['chiave' => function ($c) {
        return (string)$c['CONTO'];
    }, 'larghezza' => '130px']),
    colonna('Descrizione', function ($c) {
        return (string)$c['DESCRIZIONE'];
    }, [
        'chiave' => function ($c) {
            return (string)$c['DESCRIZIONE'];
        },
        // Rientro per livello (numero di punti nel codice), raggruppamenti in grassetto.
        'html' => function ($c) {
            $livello = substr_count((string)$c['CONTO'], '.');
            return '<span style="padding-left:' . ($livello * 14) . 'px"'
                . ((int)$c['TIPOCONTO'] === 10 ? ' class="grassetto-forte"' : '') . '>'
                . h($c['DESCRIZIONE']) . '</span>';
        },
    ]),
    colonna('Tipo', function ($c) {
        return TIPI_CONTO[(int)$c['TIPOCONTO']] ?? (string)$c['TIPOCONTO'];
    }, [
        // Ordinamento per valore numerico (-1, 0, 1, 10) su una colonna di testo.
        'chiave' => function ($c) {
            return sprintf('%03d', (int)$c['TIPOCONTO'] + 100);
        },
        'larghezza' => '140px',
        'html' => function ($c) {
            return etichetta_tipo((int)$c['TIPOCONTO']);
        },
    ]),
    colonna('Vis.', function ($c) {
        return (int)$c['VISIBILE'] === 1 ? 'Si' : 'No';
    }, [
        'chiave' => function ($c) {
            return (int)$c['VISIBILE'];
        },
        'larghezza' => '60px',
        'html' => function ($c) {
            return (int)$c['VISIBILE'] === 1
                ? '<i class="icona-piccola primary-text">visibility</i>'
                : '<i class="icona-piccola tenue">visibility_off</i>';
        },
    ]),
    colonna('Note', function ($c) {
        return (string)$c['NOTE'];
    }, ['chiave' => function ($c) {
        return (string)$c['NOTE'];
    }]),
];
$testoRicerca = function ($c) {
    return $c['CONTO'] . ' ' . $c['DESCRIZIONE'] . ' ' . $c['NOTE'];
};

$formato = (string)($_GET['formato'] ?? '');
if ($formato !== '' && $errore === null) {
    $righe = ordina_righe(filtra_testo($conti, $q, $testoRicerca), $colonne, $ord, $dir);
    $file = 'piano_dei_conti_' . prefisso();
    if ($formato === 'csv') {
        report_csv($file, $colonne, $righe);
    }
    $filtri = [];
    if ($soloVisibili) {
        $filtri[] = 'solo conti visibili';
    }
    if ($filtroTipo !== null) {
        $filtri[] = 'tipo ' . TIPI_CONTO[$filtroTipo];
    }
    if (trim($q) !== '') {
        $filtri[] = 'ricerca "' . trim($q) . '"';
    }
    $altre = ["Tabella $tabella"];
    if ($filtri) {
        $altre[] = 'Filtri: ' . implode(' - ', $filtri);
    }
    report_stampa([
        'titolo' => 'Piano dei conti',
        'file' => $file,
        'intestazione' => intestazione_report(false, false, $altre),
        'colonne' => $colonne,
        'righe' => $righe,
        'pie' => [count($righe) . ' conti stampati'],
    ]);
}

// --- pagina ------------------------------------------------------------------------
pagina_inizio('Piano dei conti', 'conti');

$azioni = pulsante_aggiorna()
    . '<button type="button" data-apri="dlg-conto" data-modo="nuovo"><i>add</i><span>Nuovo conto</span></button>'
    . pulsanti_esporta($conti !== []);
echo barra(
    'Piano dei conti',
    count($conti) . ' conti su ' . count($tutti) . " (tabella $tabella)",
    $azioni,
    [
        'cerca' => ['tabella' => 'tab-conti', 'placeholder' => 'Cerca codice o descrizione'],
        'formato' => '{n} conti su ' . count($tutti) . " (tabella $tabella)",
    ]
);

// --- filtri a chip -------------------------------------------------------------------
echo '<div class="chips">',
    '<a class="chip', $soloVisibili ? ' selezionato' : '', '" href="', h(url_con(['vis' => $soloVisibili ? null : 1])), '">',
    $soloVisibili ? '<i>check</i>' : '', '<span>Solo visibili</span></a><span class="chips-spazio"></span>';
foreach (TIPI_CONTO as $k => $t) {
    $sel = $filtroTipo === $k;
    echo '<a class="chip', $sel ? ' selezionato' : '', '" href="', h(url_con(['tipo' => $sel ? null : $k])), '">',
        $sel ? '<i>check</i>' : '', '<span>', h($t), '</span></a>';
}
echo '</div>';

if ($errore !== null) {
    echo '<div class="pagina-testo">', avviso_errore($errore), '</div>';
} else {
    echo riquadro(tabella($colonne, $conti, [
        'id' => 'tab-conti',
        'ord' => $ord,
        'dir' => $dir,
        'min' => 900,
        'vuoto' => 'Nessun conto trovato',
        'cerca' => $testoRicerca,
        'attr_riga' => function ($c) {
            return [
                'data-riga' => json_encode([
                    'codiceOriginale' => (string)$c['CONTO'],
                    'conto' => (string)$c['CONTO'],
                    'descrizione' => (string)$c['DESCRIZIONE'],
                    'note' => (string)$c['NOTE'],
                    'tipoConto' => (int)$c['TIPOCONTO'],
                    'visibile' => (int)$c['VISIBILE'],
                    '_titolo' => 'Modifica conto ' . $c['CONTO'],
                ], JSON_UNESCAPED_UNICODE),
                'data-doppio-clic' => 'modifica',
            ];
        },
        'azioni' => function ($c) {
            return pulsante_riga('edit', 'Modifica', ['data-apri' => 'dlg-conto', 'data-modo' => 'modifica'])
                . pulsante_elimina(
                    'Eliminare definitivamente il conto ' . $c['CONTO'] . ' - ' . $c['DESCRIZIONE'] . '?',
                    ['conto' => (string)$c['CONTO']]
                );
        },
    ]));
}

// --- dialogo conto -------------------------------------------------------------------
$opzTipi = [];
foreach (TIPI_CONTO as $k => $t) {
    $opzTipi[$k] = "$t  ($k)";
}
echo '<dialog id="dlg-conto" class="dlg dlg-medio" data-titolo-nuovo="Nuovo conto">',
    '<form method="post" novalidate data-valida>', csrf_campo(),
    '<input type="hidden" name="azione" value="salva">',
    '<input type="hidden" name="codiceOriginale" value="">',
    '<h6 data-titolo>Nuovo conto</h6>',
    campo_testo('conto', 'Codice conto', '', ['maxlength' => '20', 'required' => true, 'data-messaggio' => "Il codice e' obbligatorio"]),
    campo_testo('descrizione', 'Descrizione', '', ['maxlength' => '120', 'required' => true, 'data-messaggio' => "La descrizione e' obbligatoria"]),
    campo_testo('note', 'Note', '*', ['maxlength' => '120'], 'con-aiuto'),
    '<div class="aiuto">Scrivi "NO CURIA" o "NO INFORMATORE" per escludere il conto dal rendiconto corrispondente.</div>',
    campo_select('tipoConto', 'Tipo conto', $opzTipi, 0),
    '<label class="switch-riga"><span>Visibile in prima nota</span>',
    '<span class="switch"><input type="checkbox" name="visibile" value="1" checked><span></span></span></label>',
    '<div class="dlg-azioni"><button type="button" class="testo" data-chiudi>Annulla</button>',
    '<button type="submit">Salva</button></div></form></dialog>';

pagina_fine();
