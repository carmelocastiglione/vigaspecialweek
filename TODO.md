# TODO

## Alta priorità (funzionalità critiche)
- Aggiungere docente secondario per le ripetizioni e per le assegnazioni ripetizioni/orario
- Migliorare pagina assegnazione studente a ripetizione (facilitare la ricerca, la lista è dispersiva, evidenziare gli studenti segnalati (sono già evidenziati nella lista ma dovrebbero almeno comparire in alto), filtrarli per anno/corso)
- Migliorare e controllare funzionamento Orario (magari aggiungere orario studenti)
- Orario nella pagina studenti
- Orario nella pagina docenti
- Aggiungere disponibilità docenti
- Ottimizzare le pagine per carichi elevati (soprattutto dashboard e pagine studenti)
- Riabilitare il divieto di comandi distruttivi in produzione su AppServiceProvider.php
- Funzione per impersonificazione di un utente
- Mettere un limite agli utenti attivi (campo last_activity in sessions inferiore a 5 minuti?)
- Implementare registro presenze

## Media priorità (funzionalità importanti ma non critiche)
- Sistema di notifiche e/o messaggi in piattaforma
- Controllare gli svuotamenti nella pagina import (pare che non funzioni per potenziamenti e forse rinforzi, bloccandoli)
- Aggiungere pulsante per abilitare/disabilitare il login per gli studenti
- Aggiungere pulsante per mettere una modalità "manutenzione" che blocca l'accesso agli studenti tramite SSO e mantiene solo l'accesso per gli amministratori
- Abilitare il login degli studenti solo dopo una data
- Segnalazione problemi di accesso al login (nella dashboard?)
- In dashboard, controllare "avanzamento delle attività": quanti utenti hanno fatto le attività richieste (docenti che hanno inviato i rinforzi, studenti che hanno messo like alle attività, etc)
- In dashboard, aggiungere quante ripetizioni sono senza aula o slot assegnato
- Visualizzare in orario, quando assegno le ripetizioni ad uno slot, la lista delle ripetizioni assegnate a quello slot e il totale di posti disponibili (magari con una vista tipo "Riepilogo" tra le viste selezionabili)
- Aggiungere attività "cuscinetto" (tipo Help Desk) e una voce tipo "non trovo un'attività adatta"

## Bassa priorità (funzionalità opzionali o miglioramenti)
- Migliorare visualizzazione della lista delle ripetizioni create
- In segnalazione rinforzi, vorrei poter raggruppare gli studenti per corso o anno o materia, facilitando così la gestione delle segnalazioni
- Aggiungere filtri nelle pagine admin
- Pagina dei permessi utente
- Mettere scadenze per ruolo
- Al momento nella pagina di Segnalazione rinforzi, quando si assegna uno studente ad un corso di rinforzo vengono mostrati solamente i corsi disponibili per il suo anno e per quella materia. Valutare se mostrare anche corsi compatibili per altri anni o materie.

## Facoltativa (miglioramenti opzionali)
- Aggiungere import coordinatori di classe


# PROGRAMMA

| Data | Attività | Chi |
|---|---|---|
| mar 1/12 | Docenti per corso, preliminari (gruppi stimati + 1 riserva) | Dipartimenti |
| gio 3/12 | Materie di Rinforzo definitive | Coordinamento |
| gio 3/12 | Elenco delle attività esterne | Coordinamento |
| gio 3/12 | Riunione congiunta dei dipartimenti (anche raggruppamenti preliminari) | Dipartimenti |
| 3–10/12 | Inserimento delle segnalazioni al Rinforzo | Docenti |
| 7–8/12 | Ponte | — |
| mer 9/12 | Like Day | Studenti |
| 12–14/12 | Conferma dei docenti per corso, sui numeri reali | Dipartimenti |
| mar 15/12 | Gruppi: i dipartimenti dove per un anno/indirizzo c'è più di 1 gruppo, altrimenti in automatico | Dipartimenti / Coordinamento |
| mar 15/12 | Offerta di Potenziamento definitiva (proposta) | Coordinamento |
| mer 16/12 | Collegio Docenti | Collegio |
| 16–17/12 | Inviti al Rinforzo in piattaforma | Coordinamento |
| ven 18/12 | Gli studenti verificano l'invito | Studenti |
| lun 21/12 | Click Day e orario docenti | Studenti / Coordinamento |
| 13/1 | Aggiunta degli studenti con debito | Coordinamento |
| 18–22/1 | VigaSpecialWeek | — |