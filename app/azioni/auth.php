<?php
/** Accesso, ripresa della sessione, uscita. */

declare(strict_types=1);

/** Lunghezza minima di utenti.PASSWORD per contenere un hash (104). */
const LUNGHEZZA_HASH = 104;

function colonna_password_pronta(Contesto $ctx): bool
{
    try {
        $n = $ctx->scalare(
            'SELECT CHARACTER_MAXIMUM_LENGTH FROM information_schema.COLUMNS '
            . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'utenti' "
            . "AND COLUMN_NAME = 'PASSWORD'"
        );
        return (int)$n >= LUNGHEZZA_HASH;
    } catch (Throwable $e) {
        return false;
    }
}

/** Utente e societa' nel formato che l'app si aspetta (Utente/Societa.fromRow). */
function descrivi_sessione(array $s): array
{
    return [
        'utente' => [
            'ID' => $s['utente_id'],
            'IDSOCIETA' => $s['societa_id'],
            'NOME' => $s['nome'],
            'PASSWORD' => '',
            'SOCIETA' => $s['societa'],
        ],
        'societa' => [
            'ID' => $s['societa_id'],
            'DESCRIZIONE' => $s['societa'],
            'PREFISSO' => $s['prefisso'],
        ],
    ];
}

return [
    'auth.login' => function (Contesto $ctx, Parametri $par): array {
        $nome = trim($par->obbligatorio('nome'));
        $password = $par->testo('password', '');

        $attesa = tentativi_attesa($nome);
        if ($attesa > 0) {
            registro_scrivi($ctx, 'auth.bloccato', ['nome' => $nome], $nome);
            throw new ApiErrore(
                "Troppi tentativi di accesso sbagliati: riprovare fra $attesa "
                . ($attesa === 1 ? 'minuto.' : 'minuti.'),
                429
            );
        }

        $ruolo = $ctx->colonnaEsiste('utenti', 'RUOLO') ? 'u.RUOLO' : 'NULL AS RUOLO';
        $r = $ctx->riga(
            "SELECT u.ID, u.IDSOCIETA, u.NOME, u.PASSWORD, $ruolo, "
            . 's.DESCRIZIONE AS SOCIETA, s.PREFISSO '
            . 'FROM utenti u LEFT JOIN societa s ON s.ID = u.IDSOCIETA '
            . 'WHERE u.NOME = :n LIMIT 1',
            ['n' => $nome]
        );
        // Stesso messaggio per utente inesistente e password errata: non si
        // rivela a chi prova da fuori quali nomi utente esistono.
        if ($r === null || !password_verifica($password, (string)$r['PASSWORD'])) {
            tentativi_fallito($nome);
            registro_scrivi($ctx, 'auth.fallito', ['nome' => $nome], $nome);
            usleep(400000); // rallenta i tentativi a raffica
            throw new ApiErrore('Utente o password errati.', 401);
        }
        tentativi_azzera($nome);

        // Password in chiaro (o nel formato vecchio, se si usano quelle
        // moderne): si riscrive cifrata adesso che la si conosce.
        if ($password !== '' && password_da_aggiornare((string)$r['PASSWORD']) && colonna_password_pronta($ctx)) {
            try {
                $ctx->esegui(
                    'UPDATE utenti SET PASSWORD = :p WHERE ID = :id',
                    ['p' => password_cifra($password), 'id' => $r['ID']]
                );
            } catch (Throwable $e) {
                // L'accesso resta comunque valido.
            }
        }

        if ((int)$r['IDSOCIETA'] === 0 || (string)$r['PREFISSO'] === '') {
            throw new ApiErrore("L'utente non e' collegato ad alcuna societa' valida.", 403);
        }

        $sessione = [
            'utente_id' => (int)$r['ID'],
            'nome' => (string)$r['NOME'],
            'societa_id' => (int)$r['IDSOCIETA'],
            'societa' => (string)$r['SOCIETA'],
            'prefisso' => valida_prefisso((string)$r['PREFISSO']),
        ];
        if (isset(RUOLI[(string)$r['RUOLO']])) {
            $sessione['ruolo'] = (string)$r['RUOLO'];
        }
        if ((string)$r['PASSWORD'] === '') {
            $sessione['senza_password'] = 1;
        }
        $token = $ctx->nuovaSessione($sessione);
        registro_scrivi($ctx, 'auth.login');
        return ['token' => $token] + descrivi_sessione($sessione);
    },

    /** Riprende una sessione gia' aperta (es. dopo il ricaricamento della pagina). */
    'auth.sessione' => function (Contesto $ctx, Parametri $par): array {
        return descrivi_sessione($ctx->sessione());
    },

    'auth.esci' => function (Contesto $ctx, Parametri $par): bool {
        $ctx->chiudiSessione();
        return true;
    },
];
