# PrestaShop Marketplace - scheda prodotto, italiano

Versione 0.3.0. Traduzione di `MARKETPLACE_LISTING_EN.md`; modificare le quattro lingue insieme.

## Nome

Chatbot IA per WhatsApp e Instagram - DoWaba

## Descrizione breve

Chatbot con IA che risponde ai clienti su WhatsApp e Instagram 24/7 con prezzi, disponibilità e stato degli ordini del suo negozio. Può anche raccogliere ordini in chat. Senza abbonamento: paga solo le risposte.

## Vantaggi per il commerciante

I suoi clienti chiedono già su WhatsApp e Instagram: è disponibile? che taglia? dov'è il mio pacco? DoWaba AI risponde a qualsiasi ora con i dati reali del suo negozio.

- Risponda prima: l'assistente risponde giorno e notte, anche mentre lei prepara i pacchi.
- Venda in chat: mostra i prodotti con foto, prezzo e link e può preparare un ordine. L'ordine viene creato solo dopo il sì del cliente.
- Dati sempre corretti: prezzi, varianti e disponibilità vengono letti nel negozio al momento della domanda. Nessuna esportazione del catalogo, nessuna copia da aggiornare.
- Il controllo resta a lei: lettura e ordini sono due impostazioni separate. Gli ordini in chat sono disattivati finché non li attiva.
- Senza abbonamento: carichi credito e paghi a risposta, oppure usi la sua chiave Gemini o OpenAI.

## Vantaggi per i clienti

- Una risposta rapida, nell'app che usano ogni giorno.
- Foto, taglie, colori e disponibilità senza cercare nel sito.
- Stato dell'ordine e tracciamento del pacco senza aspettare l'orario d'ufficio.
- Un riepilogo chiaro con spedizione e totale prima di ogni ordine.

## Caratteristiche

Prodotti
- Ricerca per parole, categoria, riferimento o EAN
- Scheda con foto, caratteristiche e tutte le varianti, ognuna con il proprio prezzo e la propria disponibilità
- Confronto di 2 o 3 prodotti
- Verifica della disponibilità

Ordini
- Stato dell'ordine con articoli, corriere e link di tracciamento
- Ordine in chat: imposte reali, costi di spedizione reali dei suoi corrieri, importo minimo, riepilogo e conferma
- Pagamento in contrassegno, con bonifico o assegno, secondo la configurazione del negozio. Per la carta l'assistente invia il link del prodotto
- Funziona con acquisto come ospite, province e numero di identificazione quando il paese lo richiede

Clienti
- Riconosce su WhatsApp i clienti abituali dal loro numero verificato
- Ricorda i prodotti lasciati nel carrello quando scrivono
- I dati di un ordine vengono dati solo con l'e-mail dell'ordine o, su WhatsApp, al numero di telefono dell'ordine

Sicurezza
- La chiave API è conservata solo come hash; restrizione per IP facoltativa
- Due conferme contemporanee creano un solo ordine
- Registro delle richieste senza dati dei clienti, cancellato automaticamente

Lingue
- Pagine del modulo in italiano, inglese, francese, spagnolo, tedesco, polacco e turco
- L'assistente risponde nella lingua del cliente

## Installazione

1. Installi il modulo e clicchi su Configura. In seguito trova la pagina nel menu: Servizio clienti > DoWaba AI.
2. Clicchi su «Inizia», inserisca il suo indirizzo e-mail e il codice di 6 cifre che riceve. Il suo account DoWaba è aperto.
3. Nella stessa pagina chieda al suo assistente un prodotto del suo negozio.
4. Colleghi WhatsApp o Instagram.

Fa tutto nel suo back office. Non viene inviato nulla a DoWaba prima che clicchi su «Inizia»; la pagina indica che cosa verrà inviato.

Il collegamento richiede pochi minuti. WhatsApp o Instagram possono richiedere più tempo per approvare il numero o l'account.

## Altro (costi e requisiti)

- L'assistente funziona sul servizio DoWaba. Serve un account DoWaba gratuito. Il pannello DoWaba è disponibile in italiano.
- Le risposte dell'IA si pagano a parte rispetto a questo acquisto: credito prepagato da 5 USD, oppure la sua chiave Gemini o OpenAI. I nuovi account ricevono un piccolo credito di prova. Quando il credito finisce, l'assistente si ferma; nessun addebito automatico.
- WhatsApp può applicare tariffe proprie, per esempio per i messaggi delle campagne.
- Il negozio deve essere raggiungibile su internet con https.
- PHP 7.1 o più recente.

## Parole chiave

whatsapp, chatbot, chatbot ia, instagram, chat dal vivo, chatgpt, assistenza clienti, tracciamento ordini, carrello abbandonato, assistente virtuale
