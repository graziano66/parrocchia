<?php
/** Impostazioni (impostazioni_page.dart). */

declare(strict_types=1);

// --- backup: file SQL da scaricare -------------------------------------------------
if (isset($_GET['backup'])) {
    if (!amministratore()) {
        flash("Il backup e' riservato all'amministratore.", true);
        vai(url('impostazioni'));
    }
    $nome = 'backup_' . preg_replace('/[^A-Za-z0-9_]+/', '_', (string)(ctx()->config['db']['database'] ?? 'parrocchia'))
        . '_' . date('Y-m-d_Hi') . '.sql';
    @set_time_limit(300);
    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $nome . '"');
    header('Cache-Control: no-store');
    try {
        backup_scrivi(ctx());
        registro_scrivi(ctx(), 'sistema.backup');
    } catch (Throwable $e) {
        echo "\n-- ERRORE: backup incompleto: ", str_replace(["\r", "\n"], ' ', messaggio_errore($e)), "\n";
    }
    exit;
}

gestisci_post([
    'aggiorna_db' => function () {
        $n = (int)azione('sistema.aggiornaDatabase');
        return $n === 0 ? "Il database e' gia' aggiornato." : "Database aggiornato ($n modifiche).";
    },
    'chiudi' => function () {
        azione('esercizio.chiudi', ['anno' => anno_corrente()]);
        return 'Esercizio ' . anno_corrente() . " chiuso: non si puo' piu' modificare finche' non viene riaperto.";
    },
    'riapri' => function () {
        azione('esercizio.riapri', ['anno' => anno_corrente()]);
        return 'Esercizio ' . anno_corrente() . ' riaperto.';
    },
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
$anni = $tabelle = $mancanti = [];
$chiuso = false;
try {
    $anni = array_map('intval', azione('esercizio.anni'));
    $tabelle = azione('esercizio.tabelle');
    $mancanti = azione('sistema.aggiornamentiMancanti');
    $chiuso = (bool)azione('esercizio.chiuso');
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

// --- chiusura dell'esercizio ---------------------------------------------------------
echo '<article class="scheda-riga"><div class="voce-info"><i class="', $chiuso ? 'testo-errore' : 'primary-text', '">',
    $chiuso ? 'lock' : 'lock_open', '</i><div><div>Esercizio ', anno_corrente(), ': ', $chiuso ? 'chiuso' : 'aperto', '</div>',
    '<div class="tenue">', $chiuso
        ? "Movimenti, conti, centri di costo e saldi non si possono modificare."
        : "Chiudendolo, nessuno potra' piu' modificarne i dati finche' l'amministratore non lo riapre.",
    '</div></div></div>';
if (amministratore()) {
    $op = $chiuso ? 'riapri' : 'chiudi';
    $msg = $chiuso
        ? 'Riaprire l\'esercizio ' . anno_corrente() . '? Tornera\' modificabile da tutti gli utenti.'
        : 'Chiudere l\'esercizio ' . anno_corrente() . '? Nessuno potra\' piu\' modificarlo finche\' non viene riaperto.';
    echo '<form method="post" class="form-inline" data-conferma="', h($msg), '" data-conferma-ok="', $chiuso ? 'Riapri' : 'Chiudi', '">',
        csrf_campo(), '<input type="hidden" name="azione" value="', $op, '">',
        '<button type="submit" class="border"><i>', $chiuso ? 'lock_open' : 'lock', '</i><span>',
        $chiuso ? 'Riapri esercizio' : 'Chiudi esercizio', '</span></button></form>';
}
echo '</article>';

// --- database: aggiornamento, backup, password ------------------------------------------
if (amministratore()) {
    echo '<h6 class="sezione-titolo">Database</h6>';
    if ($mancanti) {
        echo '<article class="scheda-riga"><div class="voce-info"><i class="testo-errore">update</i><div><div>Aggiornamento del database da fare</div>',
            '<div class="tenue">', h(implode('; ', $mancanti)), '. Non cambia i dati esistenti: aggiunge solo tabelle e colonne.</div></div></div>',
            '<form method="post" class="form-inline" data-conferma="Aggiornare la struttura del database? Conviene scaricare prima un backup." data-conferma-ok="Aggiorna">',
            csrf_campo(), '<input type="hidden" name="azione" value="aggiorna_db">',
            '<button type="submit"><i>update</i><span>Aggiorna database</span></button></form></article>';
    }
    echo '<article class="scheda-lista">';
    if (!$mancanti) {
        echo '<div class="voce-info"><i class="primary-text">check_circle</i><div><div>Struttura del database aggiornata</div>',
            '<div class="tenue">Ruoli utente, registro delle modifiche ed esercizi chiusi sono attivi.</div></div></div>';
    }
    echo '<a class="voce-info cliccabile" href="', h(url('impostazioni', ['backup' => 1])), '"><i>download</i><div><div>Scarica backup</div>',
        '<div class="tenue">Copia completa del database in un file .sql, da reimportare con phpMyAdmin (Importa)</div></div></a>',
        '<div class="voce-info"><i>key</i><div><div>Formato delle password</div><div class="tenue">',
        password_moderne()
            ? "Moderno (bcrypt/argon2): l'app desktop non riesce piu' a leggere le password cambiate da qui."
            : "Compatibile con l'app desktop (SHA-256). Se l'app desktop non usa piu' questo database, mettere 'password_moderne' => true in app/config.php.",
        '</div></div></div></article>';
}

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
