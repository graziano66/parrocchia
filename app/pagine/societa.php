<?php
/** Societa' / Parrocchie (societa_page.dart), solo amministratore. */

declare(strict_types=1);

gestisci_post([
    'salva' => function () {
        $prefisso = post_obbligatorio('prefisso', "Il prefisso e' obbligatorio.");
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_]{0,9}$/', $prefisso)) {
            throw new ApiErrore('Prefisso: solo lettere/cifre, deve iniziare con una lettera (max 10).');
        }
        $p = [
            'descrizione' => mb_substr(post_obbligatorio('descrizione', "La descrizione e' obbligatoria."), 0, 120),
            'prefisso' => $prefisso,
        ];
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            azione('societa.aggiorna', $p + ['id' => $id]);
        } else {
            azione('societa.inserisci', $p);
        }
        return "Societa' salvata.";
    },
    'elimina' => function () {
        azione('societa.elimina', ['id' => (int)($_POST['id'] ?? 0)]);
        return "Societa' eliminata.";
    },
]);

[$ord, $dir] = ordinamento_get(0, 'asc');
$errore = null;
$righe = [];
try {
    $righe = azione('societa.elenco');
    foreach ($righe as &$s) {
        $s['ESERCIZI'] = implode(', ', azione('esercizio.anni', ['prefisso' => (string)$s['PREFISSO']]));
    }
    unset($s);
} catch (Throwable $e) {
    controlla_sessione_scaduta($e);
    $errore = messaggio_errore($e);
}

$colonne = [
    colonna('ID', function ($s) {
        return (string)$s['ID'];
    }, ['chiave' => function ($s) {
        return (int)$s['ID'];
    }, 'num' => true, 'larghezza' => '70px']),
    colonna('Descrizione', function ($s) {
        return (string)$s['DESCRIZIONE'];
    }, ['chiave' => function ($s) {
        return (string)$s['DESCRIZIONE'];
    }]),
    colonna('Prefisso tabelle', function ($s) {
        return (string)$s['PREFISSO'];
    }, ['chiave' => function ($s) {
        return (string)$s['PREFISSO'];
    }, 'larghezza' => '150px']),
    colonna('Esercizi presenti', function ($s) {
        return (string)$s['ESERCIZI'];
    }, ['chiave' => function ($s) {
        return sprintf('%03d', $s['ESERCIZI'] === '' ? 0 : substr_count($s['ESERCIZI'], ',') + 1);
    }, 'larghezza' => '30%']),
];

pagina_inizio("Societa'", 'societa');
echo barra(
    "Societa' / Parrocchie",
    count($righe) . ' enti gestiti',
    pulsante_aggiorna() . '<button type="button" data-apri="dlg-societa" data-modo="nuovo"><i>add</i><span>Nuova societa\'</span></button>'
);

if ($errore !== null) {
    echo '<div class="pagina-testo">', avviso_errore($errore), '</div>';
} else {
    echo riquadro(tabella($colonne, $righe, [
        'id' => 'tab-societa',
        'ord' => $ord,
        'dir' => $dir,
        'min' => 800,
        'attr_riga' => function ($s) {
            return [
                'data-riga' => json_encode([
                    'id' => (int)$s['ID'],
                    'descrizione' => (string)$s['DESCRIZIONE'],
                    'prefisso' => (string)$s['PREFISSO'],
                    '_titolo' => "Modifica societa'",
                ], JSON_UNESCAPED_UNICODE),
                'data-doppio-clic' => 'modifica',
            ];
        },
        'azioni' => function ($s) {
            return pulsante_riga('edit', 'Modifica', ['data-apri' => 'dlg-societa', 'data-modo' => 'modifica'])
                . pulsante_elimina(
                    'Eliminare "' . $s['DESCRIZIONE'] . "\"?\nLe tabelle contabili con prefisso \"" . $s['PREFISSO'] . '" NON vengono cancellate.',
                    ['id' => (int)$s['ID']]
                );
        },
    ]));
}

echo '<dialog id="dlg-societa" class="dlg dlg-medio" data-titolo-nuovo="Nuova societa\'">',
    '<form method="post" novalidate data-valida>', csrf_campo(),
    '<input type="hidden" name="azione" value="salva"><input type="hidden" name="id" value="0">',
    '<h6 data-titolo>Nuova societa\'</h6>',
    campo_testo('descrizione', 'Descrizione', '', ['maxlength' => '120', 'required' => true, 'data-messaggio' => "La descrizione e' obbligatoria"]),
    campo_testo('prefisso', 'Prefisso tabelle (es. bv)', '', [
        'maxlength' => '10',
        'required' => true,
        'pattern' => '[A-Za-z][A-Za-z0-9_]*',
        'data-messaggio' => 'Solo lettere/cifre, deve iniziare con una lettera',
    ], 'con-aiuto'),
    '<div class="aiuto">Le tabelle contabili si chiameranno &lt;prefisso&gt;&lt;anno&gt;conti, &lt;prefisso&gt;&lt;anno&gt;movimenti, ...</div>',
    '<div class="dlg-azioni"><button type="button" class="testo" data-chiudi>Annulla</button>',
    '<button type="submit">Salva</button></div></form></dialog>';

pagina_fine();
