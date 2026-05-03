Attività Mappa (Leaflet + CPT)
================================

Questo plugin WordPress fornisce:
- Un Custom Post Type "Attività" con tassonomia gerarchica (categorie e sotto-categorie).
- Campi personalizzati: sito, email, telefono, latitudine, longitudine, galleria (selezione immagini tramite Media Library), link social (Facebook, Instagram, X), immagine in evidenza e descrizione (editor classico di WP).
- Shortcode [attivita_mappa] che mostra una mappa OpenStreetMap via Leaflet con clustering dei marker e geolocalizzazione.
- Shortcode [attivita_ricerca] per un modulo di ricerca (da mettere nell’header) che cerca esclusivamente nelle Attività e nelle loro categorie.
- Compatibile con TranslatePress (tutte le stringhe sono internazionalizzate tramite il text domain "attivita-mappa").

Installazione
-------------
1. Copia la cartella `attivita-mappa` in `wp-content/plugins/` del tuo sito WordPress.
2. Vai in Plugin e attiva "Attività Mappa (Leaflet + CPT)".
3. Crea delle Attività inserendo latitudine e longitudine (obbligatorio per apparire in mappa). Aggiungi eventualmente: sito, email, telefono, immagine in evidenza, galleria e social.
4. Crea o assegna le categorie (gerarchiche) per le Attività.
5. Inserisci lo shortcode `[attivita_mappa]` nella pagina desiderata (per Elementor, usa un widget "Shortcode").

Attributi shortcode opzionali
-----------------------------
- height: altezza del contenitore mappa (es. `height="70vh"`).
- zoom: livello zoom di default (intero, es. `zoom="14"`).
- layout: `fixed` oppure `default` (predefinito: `default`). Con `layout="fixed"` la mappa occupa tutto lo spazio tra un header fisso alto 15vh e un footer fisso alto 15vh. Il footer fisso mostra il selettore categorie. Esempio: `[attivita_mappa layout="fixed" zoom="14"]`.

Geolocalizzazione e centratura mappa
------------------------------------
- Se l'utente accetta la geolocalizzazione e si trova all'interno della zona target (approssimata da un rettangolo che copre l'area tra Corso Venezia/Via Sempione, Corso Regio Parco, Corso Novara), la mappa viene centrata sulla posizione dell'utente.
- Se l'utente rifiuta la geolocalizzazione, o si trova fuori zona, la mappa viene centrata su Torino: Via Giulio Cesare angolo Via Feletto (lat 45.08722, lng 7.70675).
- All'avvio la mappa mostra tutti i marker delle Attività raggruppati in cluster.

Shortcode ricerca per Header
----------------------------
- Usa `[attivita_ricerca]` dentro l’Header (Elementor: widget Shortcode) per mostrare un modulo di ricerca che interroga solo le "Attività". Il form è compatto, su una sola riga (input + bottone) e non mostra le categorie per impostazione predefinita.
- Il campo di ricerca ha suggerimenti AJAX mentre digiti (autocomplete): mostra il Nome dell’attività e la sua Categoria principale; puoi navigare con frecce su/giù e premere Invio per aprire la scheda.
- Alla pressione di "Cerca" non viene caricata un’altra pagina: se ci sono risultati, la mappa filtra e centra i marker; se non ci sono risultati, appare un overlay con un messaggio.
- Attributi opzionali:
  - `placeholder`: testo del campo (default: "Cerca attività…").
  - `submit_label`: testo del bottone (default: "Cerca").
  - `show_categories`: "1" per mostrare la tendina categorie, "0" per nasconderla (default: "0").
- Esempi: `[attivita_ricerca]`, `[attivita_ricerca placeholder="Cerca…" submit_label="Vai"]`.
- Il form invia i parametri GET standard di WordPress (`s`) e forza `post_type=attivita`. Se abiliti la tendina, il parametro di filtro è `attivita_categoria` (slug del termine).

Header fisso e off-canvas menu (Elementor Pro)
-----------------------------------------------
- L'header deve essere fisso in alto e sempre visibile. Per ottenere questo, applica la classe CSS "am-fixed-header" alla sezione Header del tuo template Elementor (o al contenitore dell'header) nelle pagine dove usi lo shortcode.
- Con layout="fixed" dello shortcode, la mappa occupa lo spazio tra un header alto 15vh fisso e un footer fisso alto 15vh con il selettore categorie. La nostra CSS imposta .am-fixed-header con position: fixed; top: 0; height: 15vh; z-index: 1001.
- Crea un Header con Elementor Pro con: logo a sinistra; campo di ricerca a destra; icona/menu kebab ancora più a destra che apre un template off-canvas (Popup/Off-Canvas di Elementor) contenente il menu di navigazione.
- Nota: questo plugin non crea l'header; fornisce i dati/mappa. L'header è gestito via builder. Aggiungendo la classe proposta garantisci che resti fisso e sempre visibile.

Traduzioni
----------
- Il plugin carica il text domain `attivita-mappa` dalla cartella `/languages`. È compatibile con TranslatePress che leggerà le stringhe front-end.

Header sticky (Elementor)
-------------------------
- Dalla pagina Impostazioni (Attività → Impostazioni) puoi abilitare un Header sticky personalizzato inserendo l'ID di un Template Elementor.
- Puoi scegliere l'altezza dell'header su mobile in vh. La pagina mappa aggiungerà automaticamente un padding-top pari a tale valore per evitare sovrapposizioni.
- L'header viene reso fisso in alto su mobile e resta indipendente dal layout del tema.

Mobile (footer ricerca e altezze vh)
------------------------------------
- Su dispositivi mobili, il campo di ricerca delle attività e la selezione categorie sono fissati in basso come footer.
- Dalla pagina Impostazioni (Attività → Impostazioni) puoi scegliere l'altezza della mappa (vh) e l'altezza del footer dei campi di ricerca (vh).
- Puoi anche regolare la compattezza dei campi ricerca su mobile (percentuale): riduce dimensioni e spazi per occupare meno spazio verticale nel footer.
- Accanto al campo di ricerca è presente un pulsante Reset, traducibile con TranslatePress, con simbolo di reset.

Link contatti/social con icone
------------------------------
- Dalla pagina Impostazioni puoi scegliere un'immagine icona (URL media) e la dimensione per: Website, Email, Telefono, Facebook, Instagram.
- Gli shortcode seguenti produrranno un'icona cliccabile con il link appropriato (se è stata configurata un'icona); in mancanza, verrà mostrato un link testuale:
  - [attivita_website] → apre il sito in una nuova scheda.
  - [attivita_email] → apre il client email (mailto:).
  - [attivita_phone] → avvia la chiamata (tel:).
  - [attivita_instagram], [attivita_facebook] → aprono il profilo in nuova scheda.
- Funzionano anche nella forma generica: [attivita_field key="website|email|phone|instagram|facebook"].

Galleria: caricamento e shortcode
---------------------------------
- Nella schermata di modifica/creazione di una Attività, usa il pulsante "Seleziona immagini" nel box Dati Attività per caricare/selezionare immagini dalla Media Library. Gli ID verranno salvati automaticamente nel campo galleria.
- Shortcode: [attivita_gallery] mostra la galleria dell'Attività corrente come slider touch-friendly (swipe). Opzioni:
  - id: ID del post (opzionale; se omesso usa il post corrente)
  - size: misura immagine WP (default: "large")
  - class: classe CSS aggiuntiva per lo slider
- Esempi: [attivita_gallery], [attivita_gallery size="medium"], [attivita_gallery id="123" class="mio-slider"].

Note
----
- Le librerie Leaflet e MarkerCluster vengono caricate tramite CDN.
- Le attività senza latitudine/longitudine non vengono incluse nella mappa.
- Per la galleria, inserire gli ID media separati da virgola (es. "12,45,83").

Backend: selezione posizione (solo OSM)
----------------------------------------
- Nella schermata di modifica/creazione di una "Attività" trovi un campo di ricerca indirizzo, un pulsante "Usa la mia posizione" e una mappa.
- Puoi impostare la posizione in tre modi: digitando un indirizzo (ricerca OpenStreetMap Nominatim), cliccando sulla mappa o trascinando il marker, usando la tua geolocalizzazione.
- I campi Latitudine e Longitudine vengono aggiornati automaticamente e sono quelli salvati nel database.
- Non è richiesta alcuna chiave API: non viene utilizzato Google Places né alcun sistema di scraping.
