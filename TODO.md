# TODO

## Alta priorità (funzionalità critiche)

### Export
- Implementare esportazione like alle attività
- Implementare esportazione segnalazione rinforzi
- Implementare esportazione iscrizione studenti

### Ottimizzazioni
- Mettere un limite agli utenti attivi (campo last_activity in sessions inferiore a 10 minuti?). Aggiungere in impostazioni generali il selettore per abilitare/disabilitare la limitazione a x utenti contemporaneamente. Mostrare una pagina dove viene indicato che il limite è stato raggiunto.
- Ottimizzazione orario docenti e studenti per ricerche di massa
- Ulteriore ottimizzazione pagina scelta attività

### Scelta attività studenti
- Ottimizzazione pagina scelta corso per gli studenti (esempio: evitare di assegnare nello stesso momento più studenti allo stesso corso se i posti sono limitati = controllo capacità, verificare che sia impossibile iscriversi ad un corso pieno che diventa pieno mentre lo studente seleziona)
- Migliorare pagina admin gestione assegnazioni
- Permettere un pulsante per l'assegnazione automatica e di rifare l'assegnazione automatica degli studenti ai corsi

### Altro
- Aggiungere slot a disposizione (docenti)
- Aggiungere orario studenti nelle viste orario di admin
- Rendere la scelta delle preferenze e quella delle attività non possibile tramite switch in pannello admin
- Implementare registro presenze

## Media priorità (funzionalità importanti ma non critiche)
- Sistema di notifiche e/o messaggi in piattaforma
- Implementare backup totale db
- Miglioramenti lato orario docenti (esempio: quando assegno un docente ad uno slot, voglio vedere prima le ripetizioni già assegnate a quello slot)
- In orario admin, togliere l'assegnazione della stessa ripetizione allo stesso slot
- Controllare gli svuotamenti nella pagina import (pare che non funzioni per potenziamenti e forse rinforzi, bloccandoli)
- Abilitare il login degli studenti solo dopo una data
- In dashboard, controllare "avanzamento delle attività": quanti utenti hanno fatto le attività richieste (docenti che hanno inviato i rinforzi, studenti che hanno messo like alle attività, etc)
- In dashboard, aggiungere quante ripetizioni sono senza aula o slot assegnato
- Aggiungere attività "cuscinetto" (tipo Help Desk)

## Bassa priorità (funzionalità opzionali o miglioramenti)
- In segnalazione rinforzi, vorrei poter raggruppare gli studenti per corso o anno o materia, facilitando così la gestione delle segnalazioni
- Aggiungere filtri nelle pagine admin
- Pagina dei permessi utente
- Mettere scadenze per ruolo
- Al momento nella pagina di Segnalazione rinforzi, quando si assegna uno studente ad un corso di rinforzo vengono mostrati solamente i corsi disponibili per il suo anno e per quella materia. Valutare se mostrare anche corsi compatibili per altri anni o materie.
- Aggiungere pulsante per abilitare/disabilitare il login per gli studenti (è possibile limitare già adesso l'accesso in modalità manutenzione)

## Facoltativa (miglioramenti opzionali)
- Aggiungere import coordinatori di classe