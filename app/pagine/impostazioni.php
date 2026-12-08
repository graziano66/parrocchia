<?php
/** Impostazioni (impostazioni_page.dart). */

declare(strict_types=1);

gestisci_post([
    'esercizio' => function () {
        $anno = (int)($_POST['anno'] ?? 0);
        if (!in_array($anno, array_map('intval', azione('esercizio.anni')), true)) {
            throw new ApiErrore("L'esercizio $anno non esiste.");
        }
        imposta_periodo($anno, mese_corrente());
        return "Esercizio impostato su $anno.";
    },
    'nuovo_esercizio' => function () {
        $anno = (int)($_POST['anno'] ?? 0);
        if ($anno < 2000 || $anno > 2100) {
            throw new ApiErrore('Anno non valido.');
        }
        $anni = array_map('intval', azione('esercizio.anni'));
        if (in_array($anno, $anni, true)) {
            throw new ApiErrore("L'esercizio $anno esiste gia'.");
        }
        $precedenti = array_filter($anni, function ($a) use ($anno) {
            return $a < $anno;
        });
        $origine = $precedenti ? max($precedenti) : null;
        azione('esercizio.crea', ['anno' => $anno, 'origine' => $origine]);
        return $origine === null
            ? "Esercizio $anno creato (tabelle vuote)."
            : "Esercizio $anno creato copiando le anagrafiche da $origine.";
    },
    'ricalcola' => function () {
        $n = (int)azione('bilancio.aggiornaTotaliCapitoli');
        return "Ricalcolati i totali di $n capitoli.";
    },
]);

$errore = null;
$anni = $tabelle = [];
try {
    $anni = array_map('intval', azione('esercizio.anni'));
    $tabelle = azione('esercizio.tabelle');
} catch (Throwable $e) {
    controlla_sessione_scaduta($e);
    $errore = messaggio_errore($e);
}
$p = prefisso();
$db = $GLOBALS['CONFIG']['db'] ?? [];

pagina_inizio('Impostazioni', 'impostazioni');
echo '<div class="pagina-testo impostazioni">';
if ($errore !== null) {
    echo avviso_errore($errore);
}

// --- connessione ---------------------------------------------------------------------
echo '<h6 class="sezione-titolo">Connessione</h6><article class="scheda-lista">',
    '<div class="voce-info"><i class="primary-text">cloud_done</i><div><div>Server</div>',
    '<div class="tenue">', h(($_SERVER['HTTP_HOST'] ?? '') . ' - PHP ' . PHP_VERSION . ' - database ' . ($db['database'] ?? '')), '</div></div></div>',
    '<div class="voce-info"><i>person</i><div><div>Utente collegato</div>',
    '<div class="tenue">', h(($_SESSION['nome'] ?? '-') . ' - ' . ($_SESSION['societa'] ?? '-')), '</div></div></div>',
    '<div class="voce-info"><i>table_chart</i><div><div>Tabelle esercizio corrente</div>',
    '<div class="tenue">', h("{$p}capitoli, {$p}conti, {$p}movimenti, {$p}saldi"), '</div></div></div>',
    '</article>';

// --- esercizio -------------------------------------------------------------------------
$opzAnni = [];
foreach ($anni as $a) {
    $opzAnni[$a] = (string)$a;
}
$proposto = ($anni ? max($anni) : (int)date('Y') - 1) + 1;
echo '<h6 class="sezione-titolo">Esercizio contabile</h6><article class="scheda-riga">',
    '<form method="post" class="form-inline">', csrf_campo(), '<input type="hidden" name="azione" value="esercizio">',
    campo_select('anno', 'Esercizio attivo', $opzAnni, anno_corrente(), ['data-invia-subito' => true], 'f-esercizio'),
    '</form>',
    '<button type="button" data-apri="dlg-esercizio"><i>playlist_add</i><span>Nuovo esercizio</span></button>',
    '<form method="post" class="form-inline">', csrf_campo(), '<input type="hidden" name="azione" value="ricalcola">',
    '<button type="submit" class="border"><i>calculate</i><span>Ricalcola totali capitoli</span></button></form>',
    '</article>';

// --- tabelle ---------------------------------------------------------------------------------
echo '<h6 class="sezione-titolo">Tabelle del database</h6><article class="scheda-chip">';
foreach ($tabelle as $t) {
    $cls = strpos((string)$t, $p) === 0 ? 'chip-tabella corrente' : 'chip-tabella';
    echo '<span class="', $cls, '">', h($t), '</span>';
}
echo '</article>';

// --- sessione ---------------------------------------------------------------------------------
echo '<h6 class="sezione-titolo">Sessione</h6><article class="scheda-lista">',
    '<a class="voce-info cliccabile" href="', h(url('esci')), '"><i>logout</i><div><div>Esci dalla sessione</div>',
    '<div class="tenue">Chiude la sessione e torna alla schermata di accesso</div></div></a></article>',
    '<p class="piede tenue">Gestione Parrocchia ', VERSIONE, ' web - PHP + BeerCSS</p></div>';

// --- dialogo nuovo esercizio --------------------------------------------------------------
echo '<dialog id="dlg-esercizio" class="dlg dlg-medio">',
    '<form method="post" novalidate>', csrf_campo(), '<input type="hidden" name="azione" value="nuovo_esercizio">',
    '<h6>Nuovo esercizio contabile</h6>',
    campo_testo('anno', 'Anno', (string)$proposto, ['inputmode' => 'numeric', 'maxlength' => '4', 'data-anni' => json_encode($anni)], 'con-aiuto'),
    '<div class="aiuto" data-info-esercizio></div>',
    '<div class="dlg-azioni"><button type="button" class="testo" data-chiudi>Annulla</button>',
    '<button type="submit">Crea</button></div></form></dialog>';

pagina_fine();
