<?php
/** Registro delle modifiche: chi ha fatto cosa e quando. Solo amministratore. */

declare(strict_types=1);

/** Descrizione leggibile delle azioni registrate. */
const NOMI_AZIONI = [
    'auth.login' => 'Accesso',
    'auth.fallito' => 'Accesso fallito',
    'auth.bloccato' => 'Accesso bloccato (troppi tentativi)',
    'movimenti.inserisci' => 'Nuovo movimento',
    'movimenti.aggiorna' => 'Modifica movimento',
    'movimenti.elimina' => 'Eliminazione movimento',
    'conti.inserisci' => 'Nuovo conto',
    'conti.aggiorna' => 'Modifica conto',
    'conti.elimina' => 'Eliminazione conto',
    'capitoli.inserisci' => 'Nuovo centro di costo',
    'capitoli.aggiorna' => 'Modifica centro di costo',
    'capitoli.elimina' => 'Eliminazione centro di costo',
    'saldi.inserisci' => 'Conto aggiunto ai saldi',
    'saldi.aggiorna' => 'Modifica conto dei saldi',
    'saldi.elimina' => 'Conto tolto dai saldi',
    'bilancio.aggiornaTotaliCapitoli' => 'Ricalcolo totali centri di costo',
    'esercizio.crea' => 'Nuovo esercizio',
    'esercizio.chiudi' => 'Chiusura esercizio',
    'esercizio.riapri' => 'Riapertura esercizio',
    'societa.inserisci' => "Nuova societa'",
    'societa.aggiorna' => "Modifica societa'",
    'societa.elimina' => "Eliminazione societa'",
    'utenti.inserisci' => 'Nuovo utente',
    'utenti.aggiorna' => 'Modifica utente',
    'utenti.elimina' => 'Eliminazione utente',
    'utenti.cambiaPassword' => 'Cambio password',
    'utenti.cifraPasswordInChiaro' => 'Cifratura password in chiaro',
    'sistema.aggiornaDatabase' => 'Aggiornamento database',
    'sistema.backup' => 'Backup scaricato',
];

if (!amministratore()) {
    flash("Il registro e' riservato all'amministratore.", true);
    vai(url('movimenti'));
}

$dal = data_get('dal', date('Y-m-d', strtotime('-30 days')));
$al = data_get('al', date('Y-m-d'));
[$ord, $dir] = ordinamento_get(0, 'desc');
$errore = null;
$righe = [];
try {
    $righe = azione('registro.elenco', ['dal' => $dal, 'al' => $al, 'limite' => 2000]);
} catch (Throwable $e) {
    controlla_sessione_scaduta($e);
    $errore = messaggio_errore($e);
}

/** Dettagli in una riga: "chiave: valore, ..." (anche annidati). */
function dettagli_registro($json): string
{
    $d = json_decode((string)$json, true);
    if (!is_array($d)) {
        return (string)$json;
    }
    $parti = [];
    foreach ($d as $k => $v) {
        if ($v === null || $v === '') {
            continue;
        }
        $parti[] = $k . ': ' . (is_array($v) ? '{' . dettagli_registro(json_encode($v)) . '}' : (string)$v);
    }
    return implode(', ', $parti);
}

$colonne = [
    colonna('Data e ora', function ($r) {
        return fmt_data($r['DATA']) . ' ' . substr((string)$r['DATA'], 11, 5);
    }, ['chiave' => function ($r) {
        return (int)$r['ID'];
    }, 'num' => true, 'larghezza' => '140px']),
    colonna('Utente', function ($r) {
        return (string)$r['UTENTE'];
    }, ['chiave' => function ($r) {
        return (string)$r['UTENTE'];
    }, 'larghezza' => '130px']),
    colonna('Esercizio', function ($r) {
        return trim((string)$r['PREFISSO'] . ' ' . (string)$r['ANNO']);
    }, ['chiave' => function ($r) {
        return (string)$r['PREFISSO'] . (string)$r['ANNO'];
    }, 'larghezza' => '100px']),
    colonna('Operazione', function ($r) {
        return NOMI_AZIONI[(string)$r['AZIONE']] ?? (string)$r['AZIONE'];
    }, ['chiave' => function ($r) {
        return (string)$r['AZIONE'];
    }, 'larghezza' => '220px']),
    colonna('Dettagli', function ($r) {
        return dettagli_registro($r['DETTAGLI']);
    }),
    colonna('Indirizzo', function ($r) {
        return (string)$r['INDIRIZZO'];
    }, ['larghezza' => '120px']),
];
$cerca = function ($r) use ($colonne) {
    return implode(' ', array_map(function ($c) use ($r) {
        return (string)$c['testo']($r);
    }, $colonne));
};

$formato = (string)($_GET['formato'] ?? '');
if ($formato === 'csv' || $formato === 'stampa') {
    $vis = ordina_righe(filtra_testo($righe, (string)($_GET['q'] ?? ''), $cerca), $colonne, $ord, $dir);
    if ($formato === 'csv') {
        report_csv(nome_file('registro modifiche'), $colonne, $vis);
    }
    report_stampa([
        'titolo' => 'Registro delle modifiche',
        'file' => nome_file('registro modifiche'),
        'intestazione' => intestazione_report($dal, $al),
        'colonne' => $colonne,
        'righe' => $vis,
        'pesi' => [1.3, 1.2, 0.9, 2, 4, 1.1],
    ]);
}

pagina_inizio('Registro modifiche', 'registro');
echo barra(
    'Registro delle modifiche',
    count($righe) . ' operazioni' . (count($righe) >= 2000 ? ' (le piu\' recenti)' : ''),
    pulsante_aggiorna() . pulsanti_esporta($righe !== []),
    ['cerca' => ['tabella' => 'tab-registro', 'placeholder' => 'Cerca utente, operazione, dettagli'], 'formato' => '{n} operazioni']
);
echo '<form method="get" class="filtri" data-segue-tabella>',
    '<input type="hidden" name="p" value="registro">',
    '<input type="hidden" name="q" value="' . h((string)($_GET['q'] ?? '')) . '" data-campo-q>',
    '<input type="hidden" name="ord" value="' . $ord . '" data-campo-ord>',
    '<input type="hidden" name="dir" value="' . $dir . '" data-campo-dir>',
    campo_data('dal', 'Dal', $dal, ['data-invia-subito' => true], 'f-data'),
    campo_data('al', 'Al', $al, ['data-invia-subito' => true], 'f-data'),
    '</form>';

if ($errore !== null) {
    echo '<div class="pagina-testo">', avviso_errore($errore), '</div>';
} else {
    echo riquadro(tabella($colonne, $righe, [
        'id' => 'tab-registro',
        'ord' => $ord,
        'dir' => $dir,
        'min' => 1000,
        'cerca' => $cerca,
        'vuoto' => 'Nessuna operazione registrata nel periodo',
    ]));
}
pagina_fine();
