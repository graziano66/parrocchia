# Gestione Parrocchia — versione PHP + BeerCSS

```
Browser  →  HTTPS  →  index.php (PHP, sessione con cookie)  →  MySQL
```

## Cosa c'è

| Pagina | Funzioni |
|---|---|
| Prima nota | filtri (date, centro di costo, conto, importi), ricerca, ordinamento per colonna, nuovo / modifica / elimina, movimenti rapidi, data e conti riproposti dall'ultimo inserimento, centro di costo n. 2 proposto di default, CSV, stampa |
| Saldi cassa/banca | saldo a una data, estratto conto con progressivo, aggiungi / togli conto, CSV, stampa |
| Riepilogo schede | i 6 riepiloghi (schede normali, per centro di costo, riepilogo centri, rendiconto Curia, Informatore, Opere caritative), CSV, stampa |
| Piano dei conti | filtri "solo visibili" e per tipo, ricerca, rientri per livello, CRUD con controllo dei movimenti collegati |
| Centri di costo | ricalcolo dei totali sul periodo, CRUD |
| Bilancio | per centro di costo, per conto, controlli (anomalie) |
| Società, Utenti | solo amministratore (utente con ID 1) |
| Impostazioni | esercizio attivo, nuovo esercizio (copia anagrafiche e riporti), ricalcolo totali, tabelle |

Tema chiaro/scuro e menu compresso vengono ricordati dal browser; anno e
mese di lavoro restano per il prossimo accesso.

Nella barra laterale, sopra l'esercizio, c'è la tendina della **società**:
ogni utente può passare da una società all'altra (se l'anno scelto non
esiste per la nuova società si apre il suo esercizio più recente; se non ne ha
nessuno si va in Impostazioni per crearlo). A ogni nuovo accesso si riparte
dalla società collegata all'utente.

**Stampa**: si apre l'anteprima A4 in una nuova scheda; il pulsante
"Stampa / Salva PDF" apre la finestra di stampa del browser, da cui si può
anche scegliere "Salva come PDF".

## Struttura

```
www/                     ← contenuto da caricare nella cartella del sito
  index.php              unico punto di ingresso (?p=pagina)
  .htaccess              HTTPS obbligatorio, niente elenco cartelle
  assets/                app.css, app.js, stampa.css, icone
  app/                   NON raggiungibile dal browser (app/.htaccess)
    config.esempio.php   modello della configurazione
    core.php             avvio, sessione, periodo, utilità
    comune.php           database, permessi, password (formato sha256 dell'app desktop)
    ui.php, report.php   componenti grafici, stampa e CSV
    azioni/              tutto l'SQL: le stesse azioni dell'API Flutter, invariate
    pagine/              una pagina per voce di menu
    sessioni/            file di sessione (creata da sola)
```

Il database è lo stesso della versione desktop e della versione Flutter:
nessuna tabella da cambiare. Gli script in `../sql/` restano validi (in
particolare `2026-11-11_movimenti_rapidi.sql` per i movimenti rapidi).

## Installazione su Aruba (Hosting Linux)

Requisiti: PHP 7.4 o successivo (consigliato 8.2/8.3), estensione `pdo_mysql`
(su Aruba è già attiva), un database MySQL.

1. **PHP.** Pannello Aruba → *Hosting Linux* → *Gestione Hosting* →
   *Versione PHP*: scegliere 8.2 o 8.3.
2. **Database.** Pannello → *Database MySQL*: annotare indirizzo del server
   MySQL, nome del database (tipo `Sql1234567_1`), utente e password.
   Se il database è nuovo, importare la struttura/i dati da phpMyAdmin
   (pulsante *Gestisci* accanto al database) con un dump del database
   `parrocchie` del PC.
3. **Configurazione.** Copiare `app/config.esempio.php` come `app/config.php`
   e scriverci i dati del punto 2.
4. **Caricare via FTP** (es. FileZilla, `ftp.dominio.it`, credenziali FTP del
   pannello) tutto il **contenuto** di `www/` nella cartella principale del
   sito, compresi i file `.htaccess` (in FileZilla: *Server → Forza
   visualizzazione file nascosti*). Si può usare anche una sottocartella,
   es. `/parrocchia/`: funziona senza modifiche.
5. **HTTPS.** Pannello → *Certificati SSL*: attivare il certificato per il
   dominio. Il `.htaccess` principale reindirizza sempre su `https://`;
   se il certificato non è ancora attivo e il sito non si apre, commentare
   temporaneamente le quattro righe `Rewrite...` del `.htaccess`.
6. Aprire `https://dominio.it/` (o la sottocartella) e accedere con un utente
   esistente. Se manca l'esercizio dell'anno, il programma propone di crearlo.

### Se qualcosa non va

- *"Configurazione mancante"*: `app/config.php` non c'è o non è nella
  cartella `app`.
- *"Errore del database: SQLSTATE[HY000] [1045]..."*: utente o password del
  database sbagliati; *[2002]*: indirizzo del server MySQL sbagliato.
- *"Tabella movimenti_rapidi mancante"*: eseguire una volta
  `sql/2026-11-11_movimenti_rapidi.sql` da phpMyAdmin (togliere la riga
  `USE parrocchie;` se il database su Aruba ha un altro nome).
- Pagina bianca: mettere `'debug' => true` in `app/config.php` per vedere
  l'errore, poi rimetterlo a `false`.
- Sessione che scade dopo pochi minuti: verificare che `app/sessioni` sia
  scrivibile (permessi 755 o 775 dal client FTP).

## Provare sul PC

Con PHP installato (o la versione "zip" da windows.php.net, con
`extension=pdo_mysql` attivato nel `php.ini`):

```
cd C:\src\Parrocchia3web\www
copy app\config.esempio.php app\config.php      (e compilarlo col DB locale)
php -S localhost:8000
```

poi aprire `http://localhost:8000`.
