<?php
/**
 * Componenti dell'interfaccia (BeerCSS / Material Design 3), equivalenti ai
 * widget della versione Flutter: barra laterale (home_shell.dart),
 * BarraArchivio e campi (widgets/comuni.dart), TabellaOrdinabile.
 */

declare(strict_types=1);


/** Voci della barra laterale. Societa' e Utenti solo per l'amministratore. */
function voci_menu(): array
{
    $v = [
        ['p' => 'movimenti', 'titolo' => 'Prima nota', 'icona' => 'receipt_long', 'sezione' => "CONTABILITA'"],
        ['p' => 'saldi', 'titolo' => 'Saldi cassa/banca', 'icona' => 'account_balance_wallet'],
        ['p' => 'riepilogo', 'titolo' => 'Riepilogo schede', 'icona' => 'summarize'],
        ['p' => 'conti', 'titolo' => 'Piano dei conti', 'icona' => 'account_tree'],
        ['p' => 'capitoli', 'titolo' => 'Centri di costo', 'icona' => 'folder_open'],
        ['p' => 'rapidi', 'titolo' => 'Movimenti rapidi', 'icona' => 'bolt'],
        ['p' => 'bilancio', 'titolo' => 'Bilancio', 'icona' => 'pie_chart'],
    ];
    if (amministratore()) {
        $v[] = ['p' => 'societa', 'titolo' => "Societa'", 'icona' => 'church', 'sezione' => 'ANAGRAFICHE'];
        $v[] = ['p' => 'utenti', 'titolo' => 'Utenti', 'icona' => 'group'];
        $v[] = ['p' => 'registro', 'titolo' => 'Registro modifiche', 'icona' => 'history'];
    }
    $v[] = ['p' => 'impostazioni', 'titolo' => 'Impostazioni', 'icona' => 'settings', 'sezione' => 'SISTEMA'];
    return $v;
}

function asset(string $file): string
{
    $percorso = dirname(APP) . '/assets/' . $file;
    $v = is_file($percorso) ? filemtime($percorso) : 0;
    return 'assets/' . $file . '?v=' . $v;
}

/** <head> comune a tutte le pagine (anche il login). */
function testa_html(string $titolo): string
{
    return '<!doctype html><html lang="it"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow">'
        . '<title>' . h($titolo) . ' - Gestione Parrocchia</title>'
        . '<link rel="icon" type="image/png" href="assets/favicon.png">'
        // BeerCSS 3.13.3 e Roboto sono sul sito (assets/vendor): nessuna
        // richiesta a CDN o a Google Fonts.
        . '<link rel="stylesheet" href="' . h(asset('vendor/roboto/roboto.css')) . '">'
        . '<link rel="stylesheet" href="' . h(asset('vendor/beercss/beer.min.css')) . '">'
        . '<link rel="stylesheet" href="' . h(asset('app.css')) . '">'
        . '<script defer src="' . h(asset('app.js')) . '"></script>'
        . '</head>';
}

/** Applica subito tema e menu compresso salvati (niente lampo di colore). */
function script_preferenze(): string
{
    return '<script>try{var b=document.body;'
        . 'b.classList.add(localStorage.getItem("p3_tema")==="dark"?"dark":"light");'
        . 'if(localStorage.getItem("p3_menu")==="compatto")b.classList.add("compatto");'
        . '}catch(e){document.body.classList.add("light")}</script>';
}

/** Apre la pagina: <head>, barra laterale e inizio dell'area contenuto. */
function pagina_inizio(string $titolo, string $attiva)
{
    $anni = [anno_corrente() => true];
    try {
        foreach (azione('esercizio.anni') as $a) {
            $anni[(int)$a] = true;
        }
    } catch (Throwable $e) {
        // Si resta con il solo esercizio corrente, senza bloccare la pagina.
    }
    $anni = array_keys($anni);
    rsort($anni);

    // Societa': ogni utente puo' passare da una all'altra.
    $idSocieta = (int)($_SESSION['societa_id'] ?? 0);
    $societa = [$idSocieta => (string)($_SESSION['societa'] ?? '')];
    try {
        foreach (azione('societa.selezionabili') as $s) {
            $societa[(int)$s['ID']] = (string)$s['DESCRIZIONE'];
        }
    } catch (Throwable $e) {
        // Si resta con la sola societa' corrente.
    }
    $fissa = count($societa) < 2;

    $nome = (string)($_SESSION['nome'] ?? '');
    $iniziale = $nome === '' ? '?' : mb_strtoupper(mb_substr($nome, 0, 1));

    $classiBody = sola_lettura() ? ' class="sola-lettura"' : '';
    echo testa_html($titolo), '<body', $classiBody, '>', script_preferenze();
    echo '<div class="shell"><aside class="sidebar">';

    // --- intestazione ------------------------------------------------------
    echo '<div class="sb-testa"><i class="sb-logo">church</i>'
        . '<span class="sb-titolo solo-esteso">Parrocchia</span>'
        . '<button type="button" class="circle transparent sb-comprimi" data-comprimi title="Comprimi menu">'
        . '<i>chevron_left</i></button></div><hr class="sb-hr">';

    // --- societa', esercizio e periodo -----------------------------------------
    echo '<form method="post" class="sb-periodo">', csrf_campo(),
        '<input type="hidden" name="_periodo" value="1">',
        '<input type="hidden" name="pagina" value="' . h($attiva) . '">',
        '<div class="sb-etichetta solo-esteso">SOCIETA\'</div>',
        '<label class="sb-tendina' . ($fissa ? ' fissa' : '') . '" title="' . h($fissa ? $societa[$idSocieta] : "Societa' su cui lavorare") . '">',
        '<i>church</i><select name="societa"' . ($fissa ? ' disabled' : ' data-invia-subito') . '>';
    foreach ($societa as $id => $descrizione) {
        echo '<option value="' . $id . '"' . ($id === $idSocieta ? ' selected' : '') . '>' . h($descrizione) . '</option>';
    }
    echo '</select></label>',
        '<div class="sb-etichetta solo-esteso">ESERCIZIO</div>',
        '<label class="sb-tendina" title="Esercizio contabile"><i>event_note</i>',
        '<select name="anno" data-invia-subito>';
    foreach ($anni as $a) {
        echo '<option value="' . $a . '"' . ($a === anno_corrente() ? ' selected' : '') . '>' . $a . '</option>';
    }
    echo '</select></label>',
        '<div class="sb-etichetta solo-esteso">PERIODO</div>',
        '<label class="sb-tendina" title="Periodo"><i>date_range</i><select name="mese" data-invia-subito>';
    for ($m = 0; $m <= 12; $m++) {
        echo '<option value="' . $m . '"' . ($m === mese_corrente() ? ' selected' : '') . '>' . h(nome_mese($m)) . '</option>';
    }
    echo '</select></label>',
        '<div class="sb-date solo-esteso">' . fmt_data(data_inizio()) . ' - ' . fmt_data(data_fine()) . '</div>',
        '</form><hr class="sb-hr">';

    // --- voci di menu ---------------------------------------------------------
    echo '<div class="sb-menu">';
    foreach (voci_menu() as $v) {
        if (!empty($v['sezione'])) {
            echo '<div class="sb-sezione solo-esteso">' . h($v['sezione']) . '</div>';
        }
        $cls = $v['p'] === $attiva ? 'sb-voce attiva' : 'sb-voce';
        echo '<a class="' . $cls . '" href="' . h(url($v['p'])) . '" title="' . h($v['titolo']) . '">'
            . '<i>' . h($v['icona']) . '</i><span class="solo-esteso">' . h($v['titolo']) . '</span></a>';
    }
    echo '</div>';

    // --- tema, utente ---------------------------------------------------------
    echo '<a class="sb-voce" href="#" data-tema title="Tema chiaro/scuro">'
        . '<i data-icona-tema>dark_mode</i><span class="solo-esteso" data-testo-tema>Tema scuro</span></a>'
        . '<hr class="sb-hr">'
        . '<div class="sb-utente"><span class="sb-avatar">' . h($iniziale) . '</span>'
        . '<div class="sb-utente-testo solo-esteso"><div class="sb-nome">' . h($nome) . '</div>'
        . '<div class="sb-societa">' . h($_SESSION['societa'] ?? '') . '</div></div>'
        . '<a class="circle transparent small solo-esteso" href="' . h(url('esci')) . '" title="Esci"><i>logout</i></a>'
        . '</div>';

    echo '</aside><main class="contenuto">';

    // Avvisi fissi in cima alla pagina.
    $avvisi = [];
    try {
        if (azione('esercizio.chiuso')) {
            $avvisi[] = ['lock', 'Esercizio ' . anno_corrente() . " chiuso: i dati si possono consultare ma non modificare."];
        }
    } catch (Throwable $e) {
        // Nessun avviso se non si riesce a saperlo.
    }
    if (sola_lettura()) {
        $avvisi[] = ['visibility', 'Utente in sola lettura: i dati si possono consultare ma non modificare.'];
    }
    if (!empty($_SESSION['senza_password'])) {
        $avvisi[] = ['warning', "Il tuo utente non ha una password: chiedi all'amministratore di impostarne una."];
    }
    foreach ($avvisi as [$icona, $testo]) {
        echo '<div class="avviso-fisso"><i>', h($icona), '</i><span>', h($testo), '</span></div>';
    }
}

/** Chiude la pagina: dialogo di conferma, messaggi, script. */
function pagina_fine()
{
    echo '</main></div>';
    echo dialogo_conferma();
    echo '<div class="snackbar" id="snackbar"></div>';
    echo '<script type="application/json" id="dati-flash">' . json_script(flash_prendi()) . '</script>';
    echo '</body></html>';
}

function dialogo_conferma(): string
{
    return '<dialog id="dlg-conferma" class="dlg dlg-stretto">'
        . '<h6 data-titolo>Conferma</h6><p class="dlg-messaggio" data-messaggio></p>'
        . '<div class="dlg-azioni"><button type="button" class="testo" data-no>Annulla</button>'
        . '<button type="button" data-si>Conferma</button></div></dialog>';
}

// ---------------------------------------------------------------------------
// Barra di intestazione delle pagine (BarraArchivio)
// ---------------------------------------------------------------------------

/**
 * @param string $sottotitolo testo; se $opz['formato'] e' indicato, il JS lo
 *        riscrive durante la ricerca ({n} righe visibili, {tot} somma importi)
 * @param array  $opz cerca => [tabella, placeholder], formato
 */
function barra(string $titolo, string $sottotitolo, string $azioni = '', array $opz = []): string
{
    $sotto = '<div class="barra-sotto" id="conteggio"'
        . (isset($opz['formato']) ? ' data-formato="' . h($opz['formato']) . '"' : '')
        . '>' . h($sottotitolo) . '</div>';
    $cerca = '';
    if (!empty($opz['cerca'])) {
        $q = (string)($_GET['q'] ?? '');
        $cerca = '<div class="field small prefix border barra-cerca">'
            . '<i>search</i><input type="search" value="' . h($q) . '" placeholder="' . h($opz['cerca']['placeholder'] ?? 'Cerca...') . '"'
            . ' data-cerca-in="' . h($opz['cerca']['tabella']) . '" autocomplete="off"></div>';
    }
    return '<div class="barra"><div class="barra-titoli"><h5 class="barra-titolo">' . h($titolo) . '</h5>'
        . $sotto . '</div>' . $cerca . '<div class="barra-azioni">' . $azioni . '</div></div>';
}

/** Pulsante "Aggiorna" (ricarica la pagina con gli stessi parametri). */
function pulsante_aggiorna(): string
{
    return '<a class="button circle transparent" href="' . h(url_con([])) . '" title="Aggiorna"><i>refresh</i></a>';
}

/**
 * Pulsanti Esporta CSV / Stampa: seguono ordinamento e ricerca della tabella
 * (il JS aggiorna i parametri "ord", "dir" e "q" dei collegamenti).
 */
function pulsanti_esporta(bool $abilitati = true, array $extra = []): string
{
    $dis = $abilitati ? '' : ' disabled';
    $csv = url_con(['formato' => 'csv'] + $extra);
    $st = url_con(['formato' => 'stampa'] + $extra);
    if (!$abilitati) {
        return '<button class="border" disabled><i>table_view</i><span>Esporta CSV</span></button>'
            . '<button class="border" disabled><i>print</i><span>Stampa</span></button>';
    }
    return '<a class="button border segue-tabella" href="' . h($csv) . '"' . $dis . '><i>table_view</i><span>Esporta CSV</span></a>'
        . '<a class="button border segue-tabella" target="_blank" rel="noopener" href="' . h($st) . '"' . $dis . '><i>print</i><span>Stampa</span></a>';
}

/** Riquadro con bordo che contiene la tabella. */
function riquadro(string $contenuto): string
{
    return '<div class="riquadro">' . $contenuto . '</div>';
}

function avviso_errore(string $testo): string
{
    return '<div class="box-errore"><i>error</i><span>' . h($testo) . '</span></div>';
}

// ---------------------------------------------------------------------------
// Campi
// ---------------------------------------------------------------------------

function attributi(array $a): string
{
    $s = '';
    foreach ($a as $k => $v) {
        if ($v === null || $v === false) {
            continue;
        }
        $s .= $v === true ? ' ' . h($k) : ' ' . h($k) . '="' . h($v) . '"';
    }
    return $s;
}

function campo_testo(string $nome, string $etichetta, $valore = '', array $attr = [], string $classi = ''): string
{
    $attr += ['type' => 'text', 'name' => $nome, 'value' => (string)$valore, 'placeholder' => ' ', 'autocomplete' => 'off'];
    return '<div class="field label border ' . h($classi) . '"><input' . attributi($attr) . '>'
        . '<label>' . h($etichetta) . '</label></div>';
}

function campo_data(string $nome, string $etichetta, $valore, array $attr = [], string $classi = ''): string
{
    $attr += ['type' => 'date', 'name' => $nome, 'value' => (string)($valore ?? '')];
    return '<div class="field label border campo-data ' . h($classi) . '"><input' . attributi($attr) . '>'
        . '<label class="active">' . h($etichetta) . '</label></div>';
}

/** Campo conto con ricerca su codice e descrizione (gestito da Combo in app.js). */
function campo_conto(string $nome, string $etichetta): string
{
    return '<div class="field label prefix border combo" data-combo="' . h($nome) . '">'
        . '<i>search</i><input type="text" placeholder=" " autocomplete="off" data-combo-testo>'
        . '<label>' . h($etichetta) . '</label>'
        . '<input type="hidden" name="' . h($nome) . '" data-combo-valore>'
        . '<div class="combo-menu" hidden></div></div>';
}

/** @param array $opzioni valore => testo */
function campo_select(string $nome, string $etichetta, array $opzioni, $selezionato, array $attr = [], string $classi = ''): string
{
    $o = '';
    foreach ($opzioni as $v => $t) {
        $sel = (string)$v === (string)$selezionato ? ' selected' : '';
        $o .= '<option value="' . h($v) . '"' . $sel . '>' . h($t) . '</option>';
    }
    $attr += ['name' => $nome];
    return '<div class="field label suffix border ' . h($classi) . '"><select' . attributi($attr) . '>' . $o . '</select>'
        . '<label>' . h($etichetta) . '</label><i>arrow_drop_down</i></div>';
}

/** Pulsante icona per la colonna azioni delle tabelle. */
function pulsante_riga(string $icona, string $titolo, array $attr = []): string
{
    return '<button type="button" class="circle transparent small" title="' . h($titolo) . '"'
        . attributi($attr) . '><i>' . h($icona) . '</i></button>';
}

/**
 * Pulsante "Elimina" di una riga: piccolo form POST con conferma.
 *
 * @param array $campi campi nascosti (id, conto, ...)
 */
function pulsante_elimina(string $messaggio, array $campi, string $azione = 'elimina', string $icona = 'delete', string $titolo = 'Elimina', string $ok = 'Elimina'): string
{
    $h = '<form method="post" class="form-riga" data-conferma="' . h($messaggio) . '" data-conferma-ok="' . h($ok) . '">'
        . csrf_campo() . '<input type="hidden" name="azione" value="' . h($azione) . '">';
    foreach ($campi as $k => $v) {
        $h .= '<input type="hidden" name="' . h($k) . '" value="' . h($v) . '">';
    }
    return $h . '<button type="submit" class="circle transparent small" title="' . h($titolo) . '"><i>' . h($icona) . '</i></button></form>';
}

// ---------------------------------------------------------------------------
// Tabella (TabellaOrdinabile / TabellaNonOrdinabile)
// ---------------------------------------------------------------------------

/**
 * Colonna:
 *   titolo   intestazione (vuoto = esclusa da stampa e CSV)
 *   testo    fn($riga): string   testo della cella, anche per stampa/CSV
 *   chiave   fn($riga)           chiave di ordinamento (assente = non ordinabile)
 *   num      bool                allineata a destra, ordinamento numerico
 *   html     fn($riga): string   cella personalizzata (gia' in HTML)
 *   classe   fn($riga): string   classi aggiuntive della cella
 *   larghezza                    es. '120px'
 *   stampa   fn($riga): string   testo per la stampa (se diverso)
 */
function colonna(string $titolo, callable $testo, array $altro = []): array
{
    return ['titolo' => $titolo, 'testo' => $testo] + $altro;
}

/** Colonna di un importo, ordinabile per valore (colonnaImporto in Flutter). */
function colonna_importo(string $titolo, callable $valore, array $opz = []): array
{
    $nascondiZero = !empty($opz['nascondi_zero']);
    $testo = function ($r) use ($valore, $nascondiZero) {
        $v = (float)$valore($r);
        return $nascondiZero && abs($v) < 0.005 ? '' : fmt_importo($v);
    };
    $c = [
        'titolo' => $titolo,
        'testo' => $testo,
        'chiave' => $valore,
        'num' => true,
        'larghezza' => $opz['larghezza'] ?? '130px',
    ];
    $classi = [];
    if (!empty($opz['evidenziato'])) {
        $classi[] = 'grassetto';
    }
    if (!empty($opz['colorato'])) {
        $c['classe'] = function ($r) use ($valore, $classi) {
            return implode(' ', $classi) . ((float)$valore($r) < 0 ? ' neg' : ' pos');
        };
    } elseif ($classi) {
        $c['classe'] = function ($r) use ($classi) {
            return implode(' ', $classi);
        };
    }
    return $c;
}

/** Ordinamento stabile con la chiave di una colonna (come a video). */
function ordina_righe(array $righe, array $colonne, int $ord, string $dir): array
{
    if (!isset($colonne[$ord]['chiave'])) {
        return array_values($righe);
    }
    $f = $colonne[$ord]['chiave'];
    $num = !empty($colonne[$ord]['num']);
    $dec = [];
    foreach (array_values($righe) as $i => $r) {
        $k = $f($r);
        $dec[] = [$num ? (float)$k : minuscolo((string)$k), $i, $r];
    }
    $segno = $dir === 'desc' ? -1 : 1;
    usort($dec, function ($a, $b) use ($segno, $num) {
        $c = $num ? ($a[0] <=> $b[0]) : strcmp($a[0], $b[0]);
        if ($c !== 0) {
            return $segno * ($c < 0 ? -1 : 1);
        }
        return $a[1] <=> $b[1];
    });
    return array_column($dec, 2);
}

/** Ordinamento richiesto (parametri ord/dir) o quello predefinito. */
function ordinamento_get(int $ord, string $dir): array
{
    $o = isset($_GET['ord']) && ctype_digit((string)$_GET['ord']) ? (int)$_GET['ord'] : $ord;
    $d = ($_GET['dir'] ?? $dir) === 'desc' ? 'desc' : 'asc';
    return [$o, $d];
}

/** Filtra le righe con la ricerca testuale (stessa regola del JS). */
function filtra_testo(array $righe, string $q, callable $testo): array
{
    $q = minuscolo(trim($q));
    if ($q === '') {
        return $righe;
    }
    return array_values(array_filter($righe, function ($r) use ($q, $testo) {
        return strpos(minuscolo($testo($r)), $q) !== false;
    }));
}

/**
 * @param array $opz id, ordinabile, ord, dir, vuoto, min (px),
 *                   azioni fn($r):html, larghezza_azioni,
 *                   attr_riga fn($r):array, cerca fn($r):string,
 *                   importo fn($r):float, classe_riga fn($r):string
 */
function tabella(array $colonne, array $righe, array $opz = []): string
{
    $id = $opz['id'] ?? 'tabella';
    $ordinabile = $opz['ordinabile'] ?? true;
    $ord = (int)($opz['ord'] ?? 0);
    $dir = ($opz['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
    // Posizione originale: a parita' di chiave il JS riordina come il server.
    $righe = array_values($righe);
    foreach ($righe as $i => $r) {
        $righe[$i]['__n'] = $i;
    }
    if ($ordinabile) {
        $righe = ordina_righe($righe, $colonne, $ord, $dir);
    }
    $azioni = $opz['azioni'] ?? null;
    $ncol = count($colonne) + ($azioni ? 1 : 0);

    $h = '<table class="dati" id="' . h($id) . '"'
        . ($ordinabile ? ' data-ordinabile' : '')
        . ' style="min-width:' . (int)($opz['min'] ?? 800) . 'px"><thead><tr>';
    if ($azioni) {
        $h .= '<th class="col-azioni" style="width:' . h($opz['larghezza_azioni'] ?? '96px') . '"></th>';
    }
    foreach ($colonne as $i => $c) {
        $puo = $ordinabile && isset($c['chiave']);
        $cls = [];
        if (!empty($c['num'])) {
            $cls[] = 'num';
        }
        if ($puo) {
            $cls[] = 'ord';
            if ($i === $ord) {
                $cls[] = 'attivo ' . $dir;
            }
        }
        $h .= '<th' . attributi([
            'class' => $cls ? implode(' ', $cls) : null,
            'data-col' => (string)$i,
            'data-tipo' => !empty($c['num']) ? 'num' : 'testo',
            'style' => isset($c['larghezza']) ? 'width:' . $c['larghezza'] : null,
            'title' => $puo ? 'Ordina per ' . $c['titolo'] : null,
        ]) . '><span class="th-cont"><span>' . h($c['titolo']) . '</span>'
            . ($puo ? '<i class="freccia">arrow_upward</i>' : '') . '</span></th>';
    }
    $h .= '</tr></thead><tbody>';

    foreach ($righe as $r) {
        $attr = isset($opz['attr_riga']) ? $opz['attr_riga']($r) : [];
        $attr['data-n'] = (string)$r['__n'];
        if (isset($opz['cerca'])) {
            $attr['data-cerca'] = minuscolo($opz['cerca']($r));
        }
        if (isset($opz['importo'])) {
            $attr['data-importo'] = (string)(float)$opz['importo']($r);
        }
        if (isset($opz['classe_riga'])) {
            $attr['class'] = $opz['classe_riga']($r) ?: null;
        }
        $h .= '<tr' . attributi($attr) . '>';
        if ($azioni) {
            $h .= '<td class="col-azioni"><div class="azioni-riga">' . $azioni($r) . '</div></td>';
        }
        foreach ($colonne as $c) {
            $testo = (string)$c['testo']($r);
            $cls = [];
            if (!empty($c['num'])) {
                $cls[] = 'num';
            }
            if (isset($c['classe'])) {
                $cls[] = $c['classe']($r);
            }
            $k = ($ordinabile && isset($c['chiave'])) ? ' data-k="' . h((string)$c['chiave']($r)) . '"' : '';
            $cont = isset($c['html']) ? $c['html']($r) : h($testo);
            $h .= '<td' . ($cls ? ' class="' . h(trim(implode(' ', $cls))) . '"' : '') . $k . '>' . $cont . '</td>';
        }
        $h .= '</tr>';
    }
    $vuoto = h($opz['vuoto'] ?? 'Nessun dato da visualizzare');
    if (!$righe) {
        $h .= '<tr class="riga-vuota"><td colspan="' . $ncol . '">' . $vuoto . '</td></tr>';
    } else {
        $h .= '<tr class="riga-vuota" hidden><td colspan="' . $ncol . '">Nessun risultato per la ricerca</td></tr>';
    }
    return $h . '</tbody></table>';
}

/** Barra dei totali sotto le tabelle del bilancio. */
function totale_box(string $etichetta, float $valore, string $classe): string
{
    return '<div class="totale"><div class="totale-etichetta">' . h($etichetta) . '</div>'
        . '<div class="totale-valore ' . h($classe) . '">' . fmt_importo($valore) . ' EUR</div></div>';
}
