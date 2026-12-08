<?php
/** Societa' e utenti: riservati all'amministratore. */

declare(strict_types=1);

function verifica_colonna_password(Contesto $ctx) {
    if (!colonna_password_pronta($ctx)) {
        throw new ApiErrore(
            "La colonna utenti.PASSWORD e' ancora troppo corta per una password "
            . 'cifrata. Eseguire prima lo script sql/2026-09-02_password_cifrate.sql.'
        );
    }
}

/** Gli hash non lasciano mai il server: all'app basta sapere se e' cifrata. */
function maschera_password(array $righe): array
{
    foreach ($righe as &$r) {
        $pw = (string)$r['PASSWORD'];
        $r['STATO_PASSWORD'] = $pw === '' ? 'vuota' : (password_e_cifrata($pw) ? 'cifrata' : 'in chiaro');
        $r['PASSWORD'] = password_e_cifrata($pw) ? 'sha256$*$*' : '';
    }
    return $righe;
}

function select_utenti(Contesto $ctx): string
{
    $ruolo = $ctx->colonnaEsiste('utenti', 'RUOLO')
        ? 'u.RUOLO'
        : "CASE WHEN u.ID = 1 THEN 'admin' ELSE 'utente' END AS RUOLO";
    return "SELECT u.ID, u.IDSOCIETA, u.NOME, u.PASSWORD, $ruolo, s.DESCRIZIONE AS SOCIETA "
        . 'FROM utenti u LEFT JOIN societa s ON s.ID = u.IDSOCIETA ';
}

function verifica_lunghezza_password(string $password)
{
    if (mb_strlen($password) < PASSWORD_MIN) {
        throw new ApiErrore('La password deve avere almeno ' . PASSWORD_MIN . ' caratteri.');
    }
}

/** Ruolo richiesto per un utente; null se la colonna RUOLO non c'e' ancora. */
function ruolo_richiesto(Contesto $ctx, Parametri $par)
{
    $ruolo = $par->testo('ruolo');
    if ($ruolo === null || !$ctx->colonnaEsiste('utenti', 'RUOLO')) {
        return null;
    }
    if (!isset(RUOLI[$ruolo])) {
        throw new ApiErrore('Ruolo non valido.');
    }
    return $ruolo;
}

/** Deve restare almeno un amministratore. */
function verifica_altri_amministratori(Contesto $ctx, int $id)
{
    if (!$ctx->colonnaEsiste('utenti', 'RUOLO')) {
        return;
    }
    $altri = (int)$ctx->scalare(
        "SELECT COUNT(*) FROM utenti WHERE RUOLO = 'admin' AND ID <> :id",
        ['id' => $id]
    );
    if ($altri === 0) {
        throw new ApiErrore("Deve restare almeno un amministratore.");
    }
}

/** Il prefisso di una societa' deve essere unico. */
function verifica_prefisso_libero(Contesto $ctx, string $prefisso, int $id)
{
    $n = (int)$ctx->scalare(
        'SELECT COUNT(*) FROM societa WHERE PREFISSO = :p AND ID <> :id',
        ['p' => $prefisso, 'id' => $id]
    );
    if ($n > 0) {
        throw new ApiErrore("Il prefisso \"$prefisso\" e' gia' usato da un'altra societa'.");
    }
}

return [
    // --- societa -------------------------------------------------------------
    'societa.elenco' => function (Contesto $ctx, Parametri $par): array {
        $ctx->richiediAmministratore();
        return $ctx->righe('SELECT ID, DESCRIZIONE, PREFISSO FROM societa ORDER BY DESCRIZIONE');
    },

    'societa.inserisci' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        $prefisso = valida_prefisso($par->obbligatorio('prefisso'));
        verifica_prefisso_libero($ctx, $prefisso, 0);
        return $ctx->inserisci(
            'INSERT INTO societa (DESCRIZIONE, PREFISSO) VALUES (:d, :p)',
            ['d' => $par->obbligatorio('descrizione'), 'p' => $prefisso]
        );
    },

    'societa.aggiorna' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        $id = (int)$par->intero('id');
        $prefisso = valida_prefisso($par->obbligatorio('prefisso'));
        verifica_prefisso_libero($ctx, $prefisso, $id);
        $vecchio = (string)$ctx->scalare('SELECT PREFISSO FROM societa WHERE ID = :id', ['id' => $id]);
        if ($vecchio !== '' && $vecchio !== $prefisso) {
            $anni = anni_disponibili($ctx, $vecchio);
            if ($anni) {
                throw new ApiErrore(
                    "Impossibile cambiare il prefisso: la societa' ha gia' gli esercizi "
                    . implode(', ', $anni) . " con le tabelle $vecchio" . '...: '
                    . 'con un prefisso nuovo non sarebbero piu\' raggiungibili.'
                );
            }
        }
        return $ctx->esegui(
            'UPDATE societa SET DESCRIZIONE = :d, PREFISSO = :p WHERE ID = :id',
            [
                'd' => $par->obbligatorio('descrizione'),
                'p' => $prefisso,
                'id' => $id,
            ]
        );
    },

    /** Societa' della tendina nella barra laterale: aperta a tutti gli utenti. */
    'societa.selezionabili' => function (Contesto $ctx, Parametri $par): array {
        $ctx->sessione();
        return $ctx->righe('SELECT ID, DESCRIZIONE FROM societa ORDER BY DESCRIZIONE');
    },

    /**
     * Passa a lavorare su un'altra societa' (tendina della barra laterale):
     * da qui in poi le tabelle usate sono quelle col suo prefisso.
     * Consentito a tutti gli utenti.
     */
    'societa.seleziona' => function (Contesto $ctx, Parametri $par): array {
        $ctx->sessione();
        $r = $ctx->riga(
            'SELECT ID, DESCRIZIONE, PREFISSO FROM societa WHERE ID = :id',
            ['id' => $par->intero('id')]
        );
        if ($r === null) {
            throw new ApiErrore("Societa' non trovata.", 404);
        }
        $prefisso = valida_prefisso((string)$r['PREFISSO']);
        $_SESSION['societa_id'] = (int)$r['ID'];
        $_SESSION['societa'] = (string)$r['DESCRIZIONE'];
        $_SESSION['prefisso'] = $prefisso;
        return $r;
    },

    'societa.elimina' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        $id = (int)$par->intero('id');
        $utenti = (int)$ctx->scalare('SELECT COUNT(*) FROM utenti WHERE IDSOCIETA = :id', ['id' => $id]);
        if ($utenti > 0) {
            throw new ApiErrore("Impossibile eliminare: $utenti utenti sono collegati a questa societa'.");
        }
        $prefisso = (string)$ctx->scalare('SELECT PREFISSO FROM societa WHERE ID = :id', ['id' => $id]);
        $anni = $prefisso !== '' ? anni_disponibili($ctx, $prefisso) : [];
        if ($anni) {
            throw new ApiErrore(
                "Impossibile eliminare: la societa' ha gli esercizi " . implode(', ', $anni)
                . ' (tabelle ' . $prefisso . '...). Eliminare prima le tabelle da phpMyAdmin, dopo un backup.'
            );
        }
        return $ctx->esegui('DELETE FROM societa WHERE ID = :id', ['id' => $par->intero('id')]);
    },

    // --- utenti --------------------------------------------------------------
    'utenti.elenco' => function (Contesto $ctx, Parametri $par): array {
        $ctx->richiediAmministratore();
        return maschera_password($ctx->righe(select_utenti($ctx) . 'ORDER BY u.NOME'));
    },

    'utenti.inserisci' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        verifica_colonna_password($ctx);
        $password = $par->obbligatorio('password');
        verifica_lunghezza_password($password);
        $ruolo = ruolo_richiesto($ctx, $par);
        $campi = ['s' => $par->intero('idSocieta'), 'n' => $par->obbligatorio('nome'), 'p' => password_cifra($password)];
        if ($ruolo === null) {
            return $ctx->inserisci('INSERT INTO utenti (IDSOCIETA, NOME, PASSWORD) VALUES (:s, :n, :p)', $campi);
        }
        return $ctx->inserisci(
            'INSERT INTO utenti (IDSOCIETA, NOME, PASSWORD, RUOLO) VALUES (:s, :n, :p, :r)',
            $campi + ['r' => $ruolo]
        );
    },

    /** nuovaPassword vuota o assente = password invariata. */
    'utenti.aggiorna' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        $id = (int)$par->intero('id');
        $nuova = $par->testo('nuovaPassword', '');
        $p = ['s' => $par->intero('idSocieta'), 'n' => $par->obbligatorio('nome'), 'id' => $id];
        $set = 'IDSOCIETA = :s, NOME = :n';
        $ruolo = ruolo_richiesto($ctx, $par);
        if ($ruolo !== null) {
            if ($ruolo !== 'admin') {
                verifica_altri_amministratori($ctx, $id);
            }
            $set .= ', RUOLO = :r';
            $p['r'] = $ruolo;
        }
        if ($nuova !== '') {
            verifica_colonna_password($ctx);
            verifica_lunghezza_password($nuova);
            $set .= ', PASSWORD = :p';
            $p['p'] = password_cifra($nuova);
        }
        return $ctx->esegui("UPDATE utenti SET $set WHERE ID = :id", $p);
    },

    /** L'amministratore cambia quella di chiunque, gli altri solo la propria. */
    'utenti.cambiaPassword' => function (Contesto $ctx, Parametri $par): int {
        $id = $par->intero('id');
        if ($id !== $ctx->utenteId()) {
            $ctx->richiediAmministratore();
        }
        verifica_colonna_password($ctx);
        $password = $par->obbligatorio('password');
        verifica_lunghezza_password($password);
        return $ctx->esegui(
            'UPDATE utenti SET PASSWORD = :p WHERE ID = :id',
            ['p' => password_cifra($password), 'id' => $id]
        );
    },

    /**
     * Cifra tutte le password ancora in chiaro (quelle vuote restano vuote:
     * vanno reimpostate dall'amministratore).
     */
    'utenti.cifraPasswordInChiaro' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        verifica_colonna_password($ctx);
        $n = 0;
        foreach ($ctx->righe('SELECT ID, PASSWORD FROM utenti') as $u) {
            $pw = (string)$u['PASSWORD'];
            if ($pw !== '' && !password_e_cifrata($pw)) {
                $ctx->esegui('UPDATE utenti SET PASSWORD = :p WHERE ID = :id', ['p' => password_cifra($pw), 'id' => $u['ID']]);
                $n++;
            }
        }
        return $n;
    },

    'utenti.elimina' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        $id = (int)$par->intero('id');
        if ($id === $ctx->utenteId()) {
            throw new ApiErrore("Non puoi eliminare l'utente con cui sei entrato.");
        }
        if ($ctx->colonnaEsiste('utenti', 'RUOLO')) {
            $ruolo = (string)$ctx->scalare('SELECT RUOLO FROM utenti WHERE ID = :id', ['id' => $id]);
            if ($ruolo === 'admin') {
                verifica_altri_amministratori($ctx, $id);
            }
        } elseif ($id === 1) {
            throw new ApiErrore("L'amministratore non si puo' eliminare.");
        }
        return $ctx->esegui('DELETE FROM utenti WHERE ID = :id', ['id' => $id]);
    },
];
