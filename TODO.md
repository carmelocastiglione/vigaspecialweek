# TODO

## Alta priorità (funzionalità critiche)
- Mettere un limite agli utenti attivi (campo last_activity in sessions inferiore a 10 minuti?). Aggiungere in impostazioni generali il selettore per abilitare/disabilitare la limitazione a x utenti contemporaneamente. Mostrare una pagina dove viene indicato che il limite è stato raggiunto.
- Controllare che nella selezione delle ripetizioni, venga selezionata una ripetizione che non sia in sovrapposizione con altre attività già assegnate allo studente (indicalo nella lista dei corsi per lo studente)
- Mettere in cima alla lista i corsi preferiti dagli studenti
- Aggiungere "Assegnami ad un corso disponibile scelto dallo staff" come opzione per gli studenti
- Ottimizzazione orario docenti e studenti per ricerche di massa
- Ulteriore ottimizzazione pagina scelta attività
- Ottimizzazione pagina scelta corso per gli studenti (esempio: evitare di assegnare nello stesso momento più studenti allo stesso corso se i posti sono limitati)
- In orario admin, togliere l'assegnazione della stessa ripetizione allo stesso slot
- In admin, pagina per assegnare gli studenti non assegnati a nessun corso
- Aggiungere slot a disposizione (docenti)
- Riabilitare il divieto di comandi distruttivi in produzione su AppServiceProvider.php
- Implementare registro presenze

## Media priorità (funzionalità importanti ma non critiche)
- Sistema di notifiche e/o messaggi in piattaforma
- Miglioramenti lato orario docenti (esempio: quando assegno un docente ad uno slot, voglio vedere prima le ripetizioni già assegnate a quello slot)
- Controllare gli svuotamenti nella pagina import (pare che non funzioni per potenziamenti e forse rinforzi, bloccandoli)
- Aggiungere pulsante per abilitare/disabilitare il login per gli studenti
- Abilitare il login degli studenti solo dopo una data
- Segnalazione problemi di accesso al login (nella dashboard?)
- In dashboard, controllare "avanzamento delle attività": quanti utenti hanno fatto le attività richieste (docenti che hanno inviato i rinforzi, studenti che hanno messo like alle attività, etc)
- In dashboard, aggiungere quante ripetizioni sono senza aula o slot assegnato
- Visualizzare in orario, quando assegno le ripetizioni ad uno slot, la lista delle ripetizioni assegnate a quello slot e il totale di posti disponibili (magari con una vista tipo "Riepilogo" tra le viste selezionabili)
- Aggiungere attività "cuscinetto" (tipo Help Desk) e una voce tipo "non trovo un'attività adatta"

## Bassa priorità (funzionalità opzionali o miglioramenti)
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