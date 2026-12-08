<?php
/**
 * Configurazione di Gestione Parrocchia (versione PHP).
 *
 * Copiare questo file come  app/config.php  e compilarlo con i dati del
 * database che si leggono nel pannello di controllo Aruba
 * (Hosting Linux > Database MySQL). Il file e' protetto da app/.htaccess:
 * dal browser non si puo' scaricare.
 *
 * In alternativa, se l'hosting permette di scrivere fuori dalla cartella del
 * sito, si puo' chiamarlo  parrocchia3web_config.php  e metterlo nella
 * cartella SOPRA quella del sito.
 */
return [
    'db' => [
        // Su Aruba: l'indirizzo del server MySQL indicato nel pannello
        // (es. "89.46.111.xxx" oppure "localhost").
        'host' => 'localhost',
        'porta' => 3306,
        // Su Aruba il nome del database e l'utente sono del tipo
        // "Sql1234567_1" e "Sql1234567".
        'database' => 'parrocchie',
        'utente' => 'NOME_UTENTE_DB',
        'password' => 'PASSWORD_DB',
    ],

    // Durata della sessione senza attivita', in secondi (8 ore).
    'durata_sessione' => 8 * 3600,

    // Cartella per i file di sessione. Sugli hosting condivisi la cartella
    // predefinita puo' cancellare le sessioni dopo pochi minuti: la cartella
    // app/sessioni (protetta da .htaccess) lo evita. Vuoto = predefinita PHP.
    'cartella_sessioni' => __DIR__ . '/sessioni',

    // true solo per cercare un problema: mostra gli errori PHP e i messaggi
    // completi del database nella pagina.
    'debug' => false,

    // Formato delle password. false = compatibile con l'app desktop
    // (SHA-256 con salt). true = formato moderno di PHP (bcrypt/argon2),
    // piu' sicuro: da attivare SOLO se l'app desktop non usa piu' questo
    // database, perche' non saprebbe leggere le password cambiate dal web.
    // Le password vengono convertite al primo accesso di ciascun utente.
    'password_moderne' => false,
];
