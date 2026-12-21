# Changelog

2026-12-21:
- Il pulsante "Scopri le attività" adesso mostra le attività anche agli utenti non loggati

2026-12-16:
- Nella dashboard docenti sono visibili tutte le assegnazioni, non solo le ultime 5.

2026-12-09:
- Nella pagina di login, tolto il pulsante di accesso con email e password, sostituito con un link
- Implementata esportazione like alle attività
- Implementata esportazione segnalazione rinforzi
- Migliorata visualizzazione tabella Segnalazioni rinforzo
- Aggiunta visualizzazione orario studenti nelle viste orario di admin
- Ridisegnata la pagina di gestione assegnazioni degli studenti senza attività scelte
- Implementate assegnazioni singole e multiple per studenti che non hanno ancora scelto attività

2026-12-08:
- Aggiunta invio e gestione delle richieste di supporto
- Abilitato il divieto di comandi distruttivi in produzione

2026-12-07:
- Richieste di assegnazione per gli studenti e pagina amministrativa per gestire richieste e slot senza attività
- Le richieste di assegnazione in attesa bloccano la scelta di corsi sovrapposti fino al loro annullamento
- Le richieste in attesa sono evidenziate nell'orario studente e nella scelta corsi
- Gli studenti possono annullare solo le iscrizioni scelte autonomamente; l'origine delle nuove iscrizioni viene registrata
- Le richieste soddisfatte sono conservate e tornano in attesa se lo slot viene liberato
- La gestione degli studenti assegnati evidenzia le iscrizioni scelte autonomamente
- Aggiunta la possibilità di scegliere se rendere pubbliche le pagine scelta like, segnalazioni, orari
- La pagina delle attività del docente adesso mostra solo le attività di potenziamento proposte
- Miglioramenti alla pagina orario admin
- Pagine orario per docenti e studenti
- Pagina scelta corsi studenti con orario personale e modale per la scelta dei corsi negli slot liberi
- Nella scelta corsi vengono indicati giorni e orari delle sovrapposizioni con le attività già assegnate
- Nella scelta corsi degli studenti non sono mostrati i numeri delle ripetizioni
- Nella scelta corsi le descrizioni sono espandibili, le sovrapposizioni evidenziate e i posti non sono mostrati
- I corsi al completo non vengono mostrati nella lista di scelta degli studenti
- Nelle pagine orario e scelta corsi degli studenti le attività sono centrate; nella scelta corsi le aule non sono visualizzate
- Nella scelta corsi il pulsante di selezione non è mostrato negli slot 3
- Nella lista di scelta corsi le attività preferite sono evidenziate e mostrate per prime

2026-12-06:
- Migliorata pagina assegnazione studente a ripetizione: facilitata la ricerca tramite filtri, evidenziati gli studenti segnalati
- Aggiunta modalità "manutenzione" che permette ai soli amministratori di utilizzare la piattaforma
- Ottimizzazione delle richieste per le pagine ad alto carico lato studente
- Miglioramenti titoli delle pagine per studenti e docenti
- Aggiunta la possibilità per gli admin di impersonificare altri utenti
- Tolta la mail dalle ricerche

2026-12-05:
- Aggiunta gestione ripetizioni delle attività
- Aggiunta gestione studenti per le ripetizioni delle attività
- Aggiunta gestione assegnazione ripetizioni a slot orari
- Aggiunta gestione orario generale
- Aggiunte icone a tutte le voci del menu laterale
- Nella dashboard admin, aggiunta sezione utenti attivi
- Assegnazione studenti ai rinforzi nella pagina di amministrazione "Segnalazione rinforzi"
- Aggiunta possibilità di inserire un docente secondario per le ripetizioni e per le assegnazioni ripetizioni/orario

2026-12-03:
- Sistemazione home page
- Aggiunta scadenze nelle importazioni admin
- Pannello FAQ dinamico tramite amministrazione
- Inserito logo VSW
- Aggiunta gestione slot orari
- Creazione tabelle e modelli per le ripetizioni delle attività, studenti assegnati alle ripetizioni e orario ripetizioni

2026-12-02:
- Nella pagina admin, le aule sono visualizzate con la sigla come descrizione (es: T_02)
- Gestione classe separata (aggiunta/rimozione studenti) nella pagina delle classi sotto admin
- Sistemazione pagina attività per admin
- Sistemazione pagina like per gli admin
- Modifiche all'interfaccia dei docenti
- Filtro per docenti nella pagina admin della segnalazione rinforzi
- Rivista pagina gestione utenti
- Nella pagina dei like studenti, i risultati sono filtrati in base allo studente (biennio/triennio). Aggiunti docenti proponenti per le attività.

2026-12-01:
- Aggiunto importazione CSV per le attività di rinforzo e potenziamento
- Migliarata visualizzazione attività di potenziamento per gli studenti

2026-11-30:
- Gli studenti vedono solamente le attività di potenziamento a cui mettere like.
- Sistemazione importazione CSV: 
    - Eliminata la colonna "id coordinatore" dal file dei dipartimenti, i coordinatori dei dipartimenti devono essere importati separatamente
    - Modificato l'indirizzo delle classi per il biennio dal file delle classi, togliendo ITC e ITT e lasciando solo la parte principale dell'indirizzo (TUR, INF, etc anche per il biennio)

2026-11-19:
- Fix eliminazione dipartimento quando vi sono docenti assegnati
- Rivista la dashboard

2026-11-18:
- Aggiunta pagina importazione CSV

2026-11-17:
- Aggiunta gestione segnalazioni rinforzo nella pagina admin

2026-11-16:
- Aggiunti profili docenti e studenti
- Aggiunta assegnazioni dei docenti a classi e materie
- Aggiunta vista "le mie classi" nella pagina dei docenti
- Aggiunta vista "le mie attività" nella pagina dei docenti
- Aggiunta possibilità per i docenti di segnalare gli studenti che necessitano di rinforzo

2026-11-15:
- Aggiunta pagina like per gli studenti e per gli admin

2026-10-02:
- Aggiunta gestione attività di potenziamento e recupero

2026-10-01:
- Aggiunta gestione attività

2026-09-29:
- Aggiunta gestione classi

2026-09-28:
- Aggiunta gestione categorie
- Aggiunta gestione materie
- Aggiunta gestione aule

2026-09-27:
- Aggiunta gestione utenti
- Aggiunto scheletro sezione impostazioni
- Aggiunta gestione dipartimenti

2026-09-26:
- Revisione pagina di login
- Aggiunta possibilità di accedere tramite SSO Google
- Aggiunti permessi utente

2026-09-19:
- Creazione home page

2026-09-16:
- Prima versione