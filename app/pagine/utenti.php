<?php
/** Utenti (utenti_page.dart), solo amministratore. */

declare(strict_types=1);

gestisci_post([
    'salva' => function () {
        $id = (int)($_POST['id'] ?? 0);
        $nome = mb_substr(post_obbligatorio('nome', "Il nome e' obbligatorio."), 0, 60);
        $password = (string)($_POST['password'] ?? '');
        $idSocieta = (int)($_POST['idSocieta'] ?? 0);
        if ($idSocieta <= 0) {
            throw new ApiErrore("Scegliere la societa'.");
        }
        if ($id === 0 && $password === '') {
            throw new ApiErrore("La password e' obbligatoria.");
        }
        if ($password !== '' && mb_strlen($password) < PASSWORD_MIN) {
            throw new ApiErrore('La password deve avere almeno ' . PASSWORD_MIN . ' caratteri.');
        }
        $ruolo = isset($_POST['ruolo']) ? (string)$_POST['ruolo'] : null;
        if ($id > 0) {
            // Campo vuoto = password invariata.
            azione('utenti.aggiorna', ['id' => $id, 'idSocieta' => $idSocieta, 'nome' => $nome, 'nuovaPassword' => $password, 'ruolo' => $ruolo]);
        } else {
            azione('utenti.inserisci', ['idSocieta' => $idSocieta, 'nome' => $nome, 'password' => $password, 'ruolo' => $ruolo]);
        }
        return 'Utente salvato.';
    },
    'elimina' => function () {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$_SESSION['utente_id']) {
            throw new ApiErrore("Non puoi eliminare l'utente con cui sei entrato.");
        }
        azione('utenti.elimina', ['id' => $id]);
        return 'Utente eliminato.';
    },
    'cifra' => function () {
        $n = (int)azione('utenti.cifraPasswordInChiaro');
        return $n === 0 ? 'Nessuna password in chiaro da cifrare.' : "Cifrate $n password.";
    },
]);

[$ord, $dir] = ordinamento_get(0, 'asc');
$errore = null;
$righe = $societa = [];
try {
    $righe = azione('utenti.elenco');
    $societa = azione('societa.elenco');
} catch (Throwable $e) {
    controlla_sessione_scaduta($e);
    $errore = messaggio_errore($e);
}

$conRuoli = false;
try {
    $conRuoli = ctx()->colonnaEsiste('utenti', 'RUOLO');
} catch (Throwable $e) {
    $conRuoli = false;
}
$inChiaro = count(array_filter($righe, function ($u) {
    return $u['STATO_PASSWORD'] === 'in chiaro';
}));
$vuote = array_values(array_filter($righe, function ($u) {
    return $u['STATO_PASSWORD'] === 'vuota';
}));

$colonne = [
    colonna('ID', function ($u) {
        return (string)$u['ID'];
    }, ['chiave' => function ($u) {
        return (int)$u['ID'];
    }, 'num' => true, 'larghezza' => '70px']),
    colonna('Nome utente', function ($u) {
        return (string)$u['NOME'];
    }, ['chiave' => function ($u) {
        return (string)$u['NOME'];
    }, 'larghezza' => '25%']),
    colonna("Societa'", function ($u) {
        return (string)$u['SOCIETA'];
    }, ['chiave' => function ($u) {
        return (string)$u['SOCIETA'];
    }]),
    colonna('Ruolo', function ($u) {
        return RUOLI[(string)$u['RUOLO']] ?? (string)$u['RUOLO'];
    }, ['chiave' => function ($u) {
        return (string)$u['RUOLO'];
    }, 'larghezza' => '150px']),
    colonna('Password', function ($u) {
        return (string)$u['STATO_PASSWORD'];
    }, [
        'chiave' => function ($u) {
            return (string)$u['STATO_PASSWORD'];
        },
        'larghezza' => '150px',
        'html' => function ($u) {
            switch ($u['STATO_PASSWORD']) {
                case 'cifrata':
                    return '<span class="con-icona"><i class="icona-piccola primary-text">lock</i>cifrata</span>';
                case 'vuota':
                    return '<span class="con-icona"><i class="icona-piccola testo-errore">warning</i>nessuna</span>';
            }
            return '<span class="con-icona"><i class="icona-piccola testo-errore">lock_open</i>in chiaro</span>';
        },
    ]),
];

pagina_inizio('Utenti', 'utenti');
$nuovo = $societa
    ? '<button type="button" data-apri="dlg-utente" data-modo="nuovo"><i>person_add</i><span>Nuovo utente</span></button>'
    : '<button type="button" data-avviso="Creare prima almeno una societa\'."><i>person_add</i><span>Nuovo utente</span></button>';
$cifra = $inChiaro > 0
    ? '<form method="post" class="form-inline" data-conferma="Cifrare le ' . $inChiaro . ' password ancora in chiaro? Gli utenti continueranno ad accedere con la stessa password." data-conferma-ok="Cifra">'
        . csrf_campo() . '<input type="hidden" name="azione" value="cifra">'
        . '<button type="submit" class="border"><i>lock</i><span>Cifra password in chiaro</span></button></form>'
    : '';
echo barra('Utenti', count($righe) . " utenti abilitati all'accesso", pulsante_aggiorna() . $cifra . $nuovo);
if ($vuote) {
    echo '<div class="pagina-testo">', avviso_errore(
        'Utenti senza password (chiunque conosca il nome puo\' entrare): '
        . implode(', ', array_column($vuote, 'NOME')) . '. Impostare una password con "Modifica".'
    ), '</div>';
}

if ($errore !== null) {
    echo '<div class="pagina-testo">', avviso_errore($errore), '</div>';
} else {
    echo riquadro(tabella($colonne, $righe, [
        'id' => 'tab-utenti',
        'ord' => $ord,
        'dir' => $dir,
        'min' => 780,
        'attr_riga' => function ($u) {
            return [
                'data-riga' => json_encode([
                    'id' => (int)$u['ID'],
                    'nome' => (string)$u['NOME'],
                    'idSocieta' => (int)$u['IDSOCIETA'],
                    'ruolo' => (string)$u['RUOLO'],
                    'password' => '',
                    '_titolo' => 'Modifica utente',
                ], JSON_UNESCAPED_UNICODE),
                'data-doppio-clic' => 'modifica',
            ];
        },
        'azioni' => function ($u) {
            return pulsante_riga('edit', 'Modifica', ['data-apri' => 'dlg-utente', 'data-modo' => 'modifica'])
                . pulsante_elimina('Eliminare l\'utente "' . $u['NOME'] . '"?', ['id' => (int)$u['ID']]);
        },
    ]));
}

$opzSocieta = [];
foreach ($societa as $s) {
    $opzSocieta[(int)$s['ID']] = (string)$s['DESCRIZIONE'];
}
// Le password sono cifrate e non recuperabili: in modifica il campo parte
// vuoto e, se resta vuoto, la password non viene toccata.
echo '<dialog id="dlg-utente" class="dlg dlg-medio" data-titolo-nuovo="Nuovo utente">',
    '<form method="post" novalidate data-valida>', csrf_campo(),
    '<input type="hidden" name="azione" value="salva"><input type="hidden" name="id" value="0">',
    '<h6 data-titolo>Nuovo utente</h6>',
    campo_testo('nome', 'Nome utente', '', ['maxlength' => '60', 'required' => true, 'data-messaggio' => "Il nome e' obbligatorio"]),
    '<div class="field label border con-aiuto"><input type="password" name="password" placeholder=" " maxlength="60"',
    ' autocomplete="new-password" data-password-utente>',
    '<label data-etichetta-nuovo="Password" data-etichetta-modifica="Nuova password (vuoto = invariata)">Password</label></div>',
    '<div class="aiuto">Almeno ', PASSWORD_MIN, ' caratteri. Viene salvata cifrata e non e\' piu\' leggibile: si puo\' solo reimpostare.</div>',
    campo_select('idSocieta', "Societa'", $opzSocieta, array_key_first($opzSocieta) ?? ''),
    $conRuoli
        ? campo_select('ruolo', 'Ruolo', RUOLI, 'utente')
        : '<div class="aiuto">Per scegliere il ruolo (amministratore, utente, sola lettura) aggiornare il database da Impostazioni.</div>',
    '<div class="dlg-azioni"><button type="button" class="testo" data-chiudi>Annulla</button>',
    '<button type="submit">Salva</button></div></form></dialog>';

pagina_fine();
