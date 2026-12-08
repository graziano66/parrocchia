<?php
/**
 * Accesso (login_page.dart). Dopo il login si riparte dall'anno/mese
 * dell'ultimo utilizzo; se quell'esercizio non esiste ancora si propone di
 * crearlo, copiando le anagrafiche dall'esercizio precedente.
 */

declare(strict_types=1);

/** Anni esistenti per la societa' dell'utente appena collegato. */
function anni_societa(): array
{
    try {
        return array_map('intval', azione('esercizio.anni'));
    } catch (Throwable $e) {
        return [];
    }
}

/** Esercizio precedente piu' vicino a $anno (da cui copiare), o null. */
function esercizio_origine(int $anno, array $anni)
{
    $precedenti = array_filter($anni, function ($a) use ($anno) {
        return $a < $anno;
    });
    return $precedenti ? max($precedenti) : null;
}

function entra(int $anno, int $mese)
{
    $_SESSION['pronto'] = 1;
    unset($_SESSION['esercizio_mancante']);
    imposta_periodo($anno, $mese);
    vai('./');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        verifica_csrf();
        $op = (string)($_POST['azione'] ?? '');

        if ($op === 'login') {
            azione('auth.login', [
                'nome' => (string)($_POST['nome'] ?? ''),
                'password' => (string)($_POST['password'] ?? ''),
            ]);
            $_SESSION['scadenza'] = time() + (int)($GLOBALS['CONFIG']['durata_sessione'] ?? 8 * 3600);
            [$anno, $mese] = periodo_salvato();
            if (azione('esercizio.esiste', ['anno' => $anno])) {
                entra($anno, $mese);
            }
            $_SESSION['esercizio_mancante'] = $anno;
            $_SESSION['mese_salvato'] = $mese;
            vai('./');
        }

        // Le operazioni seguenti valgono solo fra login e scelta esercizio.
        if (empty($_SESSION['utente_id']) || empty($_SESSION['esercizio_mancante'])) {
            vai('./');
        }
        $anno = (int)$_SESSION['esercizio_mancante'];

        if ($op === 'crea_esercizio') {
            $origine = esercizio_origine($anno, anni_societa());
            azione('esercizio.crea', ['anno' => $anno, 'origine' => $origine]);
            flash($origine === null
                ? "Esercizio $anno creato (tabelle vuote)."
                : "Esercizio $anno creato copiando le anagrafiche da $origine.");
            entra($anno, (int)($_SESSION['mese_salvato'] ?? 0));
        }
        if ($op === 'usa_esercizio') {
            $altro = (int)($_POST['anno'] ?? 0);
            if (in_array($altro, anni_societa(), true)) {
                entra($altro, 0);
            }
        }
        if ($op === 'annulla') {
            esci();
        }
    } catch (Throwable $e) {
        flash(messaggio_errore($e), true);
    }
    vai('./');
}

// ---------------------------------------------------------------------------
// Pagina
// ---------------------------------------------------------------------------

$messaggi = flash_prendi();
if (!empty($_SESSION['scaduta'])) {
    $messaggi[] = ['testo' => 'Sessione scaduta: accedere di nuovo.', 'errore' => true];
    unset($_SESSION['scaduta']);
}
$mancante = !empty($_SESSION['utente_id']) && !empty($_SESSION['esercizio_mancante'])
    ? (int)$_SESSION['esercizio_mancante'] : null;

echo testa_html('Accesso'), '<body class="pagina-login">', script_preferenze();
echo '<main class="login-centro"><article class="login-card">',
    '<div class="login-logo"><i>church</i></div>',
    '<h5 class="login-titolo">Gestione Parrocchia</h5>',
    '<div class="login-sotto">Contabilita\' parrocchiale</div>';

foreach ($messaggi as $m) {
    echo $m['errore']
        ? avviso_errore($m['testo'])
        : '<div class="box-info"><i>info</i><span>' . h($m['testo']) . '</span></div>';
}

if ($mancante !== null) {
    // --- esercizio da creare ------------------------------------------------
    $anni = anni_societa();
    $origine = esercizio_origine($mancante, $anni);
    $prefisso = ($_SESSION['prefisso'] ?? '') . $mancante;
    echo '<h6 class="login-domanda">Nuovo esercizio ', $mancante, '</h6><p>';
    if ($origine === null) {
        echo "Le tabelle dell'esercizio ", $mancante, ' non esistono.<br>Vuoi crearle vuote (',
            h("{$prefisso}capitoli, {$prefisso}conti, {$prefisso}movimenti, {$prefisso}saldi"), ')?';
    } else {
        echo "Le tabelle dell'esercizio ", $mancante, ' non esistono.<br>',
            "Vuoi crearle copiando piano dei conti e centri di costo dall'esercizio ", $origine, '?';
    }
    echo '</p><form method="post" class="login-scelte">', csrf_campo(),
        '<button type="submit" name="azione" value="annulla" class="testo">Annulla</button>';
    if ($anni) {
        $ultimo = max($anni);
        echo '<input type="hidden" name="anno" value="', $ultimo, '">',
            '<button type="submit" name="azione" value="usa_esercizio" class="border">Apri il ', $ultimo, '</button>';
    }
    echo '<button type="submit" name="azione" value="crea_esercizio"><i>playlist_add</i><span>Crea</span></button></form>';
} else {
    // --- credenziali ----------------------------------------------------------
    echo '<form method="post" class="login-form" data-attesa>', csrf_campo(),
        '<input type="hidden" name="azione" value="login">',
        '<div class="field label prefix border"><i>person</i>',
        '<input type="text" name="nome" placeholder=" " required autofocus autocomplete="username">',
        '<label>Utente</label></div>',
        '<div class="field label prefix border"><i>lock</i>',
        '<input type="password" name="password" placeholder=" " autocomplete="current-password">',
        '<label>Password</label></div>',
        '<button type="submit" class="login-accedi"><i>login</i><span>Accedi</span></button>',
        '</form>';
}
echo '</article></main>', dialogo_conferma(),
    '<div class="snackbar" id="snackbar"></div><script type="application/json" id="dati-flash">[]</script>',
    '</body></html>';
