-- Gestione Parrocchia: ruoli utente, registro delle modifiche, esercizi chiusi.
--
-- Di solito NON serve eseguirlo a mano: lo fa l'amministratore dal programma
-- (Impostazioni > Database > "Aggiorna database"). Questo file serve solo se
-- si preferisce phpMyAdmin (scheda SQL). Non cambia i dati esistenti.
-- Se la colonna RUOLO esiste gia', la prima istruzione da' errore: ignorarlo.

ALTER TABLE utenti ADD COLUMN RUOLO varchar(20) NOT NULL DEFAULT 'utente';
UPDATE utenti SET RUOLO = 'admin' WHERE ID = 1;

CREATE TABLE IF NOT EXISTS esercizi_chiusi (
  PREFISSO varchar(40) NOT NULL,
  ANNO int(11) NOT NULL,
  UTENTE varchar(60) DEFAULT NULL,
  DATA datetime DEFAULT NULL,
  PRIMARY KEY (PREFISSO, ANNO)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS registro (
  ID int(11) NOT NULL AUTO_INCREMENT,
  DATA datetime NOT NULL,
  IDUTENTE int(11) DEFAULT NULL,
  UTENTE varchar(60) DEFAULT NULL,
  PREFISSO varchar(40) DEFAULT NULL,
  ANNO int(11) DEFAULT NULL,
  AZIONE varchar(60) NOT NULL,
  DETTAGLI text,
  INDIRIZZO varchar(45) DEFAULT NULL,
  PRIMARY KEY (ID),
  KEY IX_REGISTRO_DATA (DATA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
