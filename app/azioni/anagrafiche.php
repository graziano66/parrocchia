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
        $r['PASSWORD'] = password_e_cifrata((string)$r['PASSWORD']) ? 'sha256$*$*' : '';
    }
    return $righe;
}

const SELECT_UTENTI = 'SELECT u.ID, u.IDSOCIETA, u.NOME, u.PASSWORD, s.DESCRIZIONE AS SOCIETA '
    . 'FROM utenti u LEFT JOIN societa s ON s.ID = u.IDSOCIETA ';

return [
    // --- societa -------------------------------------------------------------
    'societa.elenco' => function (Contesto $ctx, Parametri $par): array {
        $ctx->richiediAmministratore();
        return $ctx->righe('SELECT ID, DESCRIZIONE, PREFISSO FROM societa ORDER BY DESCRIZIONE');
    },

    'societa.inserisci' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        return $ctx->inserisci(
            'INSERT INTO societa (DESCRIZIONE, PREFISSO) VALUES (:d, :p)',
            ['d' => $par->obbligatorio('descrizione'), 'p' => valida_prefisso($par->obbligatorio('prefisso'))]
        );
    },

    'societa.aggiorna' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        return $ctx->esegui(
            'UPDATE societa SET DESCRIZIONE = :d, PREFISSO = :p WHERE ID = :id',
            [
                'd' => $par->obbligatorio('descrizione'),
                'p' => valida_prefisso($par->obbligatorio('prefisso')),
                'id' => $par->intero('id'),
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
        return $ctx->esegui('DELETE FROM societa WHERE ID = :id', ['id' => $par->intero('id')]);
    },

    // --- utenti --------------------------------------------------------------
    'utenti.elenco' => function (Contesto $ctx, Parametri $par): array {
        $ctx->richiediAmministratore();
        return maschera_password($ctx->righe(SELECT_UTENTI . 'ORDER BY u.NOME'));
    },

    'utenti.inserisci' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        verifica_colonna_password($ctx);
        return $ctx->inserisci(
            'INSERT INTO utenti (IDSOCIETA, NOME, PASSWORD) VALUES (:s, :n, :p)',
            [
                's' => $par->intero('idSocieta'),
                'n' => $par->obbligatorio('nome'),
                'p' => password_cifra($par->obbligatorio('password')),
            ]
        );
    },

    /** nuovaPassword vuota o assente = password invariata. */
    'utenti.aggiorna' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        $nuova = $par->testo('nuovaPassword', '');
        $p = ['s' => $par->intero('idSocieta'), 'n' => $par->obbligatorio('nome'), 'id' => $par->intero('id')];
        if ($nuova === '') {
            return $ctx->esegui('UPDATE utenti SET IDSOCIETA = :s, NOME = :n WHERE ID = :id', $p);
        }
        verifica_colonna_password($ctx);
        $p['p'] = password_cifra($nuova);
        return $ctx->esegui(
            'UPDATE utenti SET IDSOCIETA = :s, NOME = :n, PASSWORD = :p WHERE ID = :id',
            $p
        );
    },

    /** L'amministratore cambia quella di chiunque, gli altri solo la propria. */
    'utenti.cambiaPassword' => function (Contesto $ctx, Parametri $par): int {
        $id = $par->intero('id');
        if ($id !== $ctx->utenteId()) {
            $ctx->richiediAmministratore();
        }
        verifica_colonna_password($ctx);
        return $ctx->esegui(
            'UPDATE utenti SET PASSWORD = :p WHERE ID = :id',
            ['p' => password_cifra($par->obbligatorio('password')), 'id' => $id]
        );
    },

    'utenti.elimina' => function (Contesto $ctx, Parametri $par): int {
        $ctx->richiediAmministratore();
        $id = $par->intero('id');
        if ($id === 1) {
            throw new ApiErrore("L'amministratore non si puo' eliminare.");
        }
        return $ctx->esegui('DELETE FROM utenti WHERE ID = :id', ['id' => $id]);
    },
];
