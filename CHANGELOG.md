# Changelog

What changes on nerdz.eu for its users, newest first. Every change worth telling goes under
**Unreleased**, in Italian and in English. A release moves it under a new version
(`## X.Y.Z - YYYY-MM-DD`, [Semantic Versioning](https://semver.org/): MINOR for features, PATCH
for fixes) and leaves Unreleased empty. Merged into master, a version is tagged `vX.Y.Z`
(.github/workflows/tag.yml); once deployed, it is announced in the
[Nerdz](https://www.nerdz.eu/Nerdz:) project (tools/announce.php). Versions keep the sections
`### Italiano` and `### English`, both required (class/Changelog.class.php checks them).

## Unreleased

## 1.11.0 - 2026-12-30

### Italiano

- Le tendenze sono quelle del momento: al posto degli hashtag più usati di sempre, quelli di cui si
  parla adesso. Contano gli usi e i commenti, sempre meno col passare dei giorni, quante persone ne
  parlano e i voti dei post.
- Nel profilo ci sono gli hashtag più usati dall'utente.
- Le versioni precedenti di un post o di un commento modificato mostrano le anteprime delle immagini
  e dei video, come l'ultima: prima erano sempre espansi.
- Un post modificato in una lista mantiene le anteprime delle immagini e dei video: prima restavano
  espansi fino al ricaricamento della pagina.

### English

- The trends are the ones of the moment: in place of the most used hashtags ever, the ones people
  talk about now. The uses and the comments count, less and less as the days pass, with how many
  people talk about it and the votes of the posts.
- The profile shows the hashtags the user uses the most.
- The earlier versions of an edited post or comment show the previews of the images and of the
  videos, like the latest one: they were always expanded.
- A post edited in a list keeps the previews of its images and videos: they stayed expanded until the
  page was loaded again.

## 1.10.0 - 2026-12-28

### Italiano

- Chi ha creato un'applicazione può eliminarla, da Preferenze > Applicazioni > Gestisci: chi la usa
  viene scollegato, ciò che è stato scritto usandola rimane.

### English

- Who made an application can delete it, in Settings > Applications > Manage: who uses it is
  disconnected, what was written with it stays.

## 1.9.0 - 2026-12-28

### Italiano

- Le applicazioni ufficiali di NERDZ hanno l'etichetta "Ufficiale" nella lista delle
  [applicazioni](https://www.nerdz.eu/applications.php), dove sono le prime, e nella pagina in cui
  si autorizzano: un'applicazione che ne ha solo il nome si riconosce.

### English

- The official applications of NERDZ have an "Official" badge in the list of the
  [applications](https://www.nerdz.eu/applications.php), where they come first, and in the page that
  authorizes them: an application that only takes their name can be told apart.

## 1.8.0 - 2026-12-28

### Italiano

- La lista delle [applicazioni](https://www.nerdz.eu/applications.php) che usano NERDZ, fatte dai suoi
  utenti: nome, descrizione, autore e permessi. Ci sono solo quelle che il loro autore sceglie di
  mostrare, da Preferenze > Applicazioni.
- API: ciò che non esiste (un post, un commento, un messaggio, un utente o un progetto) risponde 404,
  non più 400.

### English

- The list of the [applications](https://www.nerdz.eu/applications.php) that use NERDZ, made by its
  users: name, description, author and permissions. It has only the ones whose author chooses to show
  them, in Settings > Applications.
- API: what does not exist (a post, a comment, a message, a user or a project) answers 404, no longer
  400.

## 1.7.1 - 2026-12-28

### Italiano

- Chi ha un nome o un cognome che finisce con à, í o я può registrarsi e salvare le impostazioni.
- I link con le lettere accentate (…/wiki/Perché, città.it) e quelli che iniziano con Https:// sono cliccabili.
- Una menzione dentro un link mostra il nome, non più del codice HTML.
- Nelle liste, l'immagine di una pagina condivisa porta alla pagina.
- Chi è nella blacklist non compare più nelle anteprime delle notifiche, e i suoi post sulle bacheche
  altrui non si aprono più neanche dal link diretto.
- Aprire un post con un solo commento segna la notifica come letta.
- Si può commentare "+1" dopo un "1".
- Una riga vuota nella whitelist o nei membri di un progetto non dà più errore.
- La notifica di un messaggio privato, o di una reazione a un messaggio privato, apre la
  conversazione con chi l'ha inviata, non più solo la pagina dei messaggi.

### English

- Who has a name or a surname that ends with à, í or я can register and save the settings.
- The links with accented letters (…/wiki/Perché, città.it) and the ones that start with Https:// can be clicked.
- A mention inside a link shows the name, no longer some HTML code.
- In the lists, the image of a shared page leads to the page.
- Who is in the blacklist no longer appears in the previews of the notifications, and their posts on
  the boards of others don't open anymore, not even from the direct link.
- Opening a post with a single comment marks its notification as read.
- "+1" can be commented after a "1".
- An empty line in the whitelist or in the members of a project is no longer an error.
- The notification of a private message, or of a reaction to one, opens the conversation with who
  sent it, no longer just the page of the messages.

## 1.7.0 - 2026-12-27

### Italiano

- Chi segnala un bug in NERDZilla e sceglie di aprire una issue la scrive col proprio account GitHub:
  dopo il post si apre la pagina di GitHub già compilata, da controllare e inviare.

### English

- Who reports a bug in NERDZilla and chooses to open an issue writes it with their own GitHub
  account: after the post, GitHub's page opens already filled in, to check and send.

## 1.6.1 - 2026-12-27

### Italiano

- Nella home, chi segui e torna online sale in cima alla lista con la sua immagine del profilo, non
  più con quella grigia predefinita.

### English

- In the home, a user you follow who comes online goes to the top of the list with their profile
  picture, no longer with the grey default one.

## 1.6.0 - 2026-12-27

### Italiano

- I nuovi post compaiono da soli anche nei profili e nei progetti, come nella home.
- Un post o un commento modificato si aggiorna da solo, e uno eliminato sparisce, senza ricaricare
  la pagina.
- Sicurezza: il segreto di un'applicazione si vede solo quando viene creato, e nel database ne resta
  solo l'hash. Le applicazioni continuano a usare quello che hanno; chi l'ha perso ne crea uno nuovo
  dalle preferenze.

### English

- The new posts appear by themselves on the profiles and the projects too, as in the home.
- A post or a comment that is edited updates by itself, and a deleted one goes away, without loading
  the page again.
- Security: the secret of an application is shown only when it is made, and the database keeps only
  its hash. The applications keep using the one they have; who lost it makes a new one in the
  preferences.

## 1.5.0 - 2026-12-27

### Italiano

- I nuovi post compaiono da soli in cima alla home. Se stai leggendo più in basso, o scrivendo, ti
  aspettano dietro un pulsante e la pagina non si sposta.
- I nuovi commenti compaiono da soli sotto i post che hanno i commenti aperti, anche mentre scrivi.

### English

- The new posts appear by themselves at the top of the home. If you are reading further down, or
  writing, they wait behind a button and the page does not move.
- The new comments appear by themselves below the posts that have the comments open, even while you
  write.

## 1.4.3 - 2026-12-25

### Italiano

- Sicurezza: le chiavi di accesso delle app sono salvate come hash, quindi chi leggesse il
  database non potrebbe usarle. Non serve accedere di nuovo.
- Un'applicazione può chiedere solo i permessi con cui è stata registrata.

### English

- Security: the access keys of the apps are stored hashed, so who read the database could not use
  them. There is no need to log in again.
- An application can ask only for the permissions it was registered with.

## 1.4.2 - 2026-12-25

### Italiano

- Scorrendo i post con un hashtag, o i risultati di una ricerca, non mancano e non si ripetono più
  dei post.
- Cercare un hashtag in un profilo o in un progetto mostra solo i post di quel profilo o progetto.
- Nel profilo si possono salvare anche gli indirizzi di x.com, i siti con lettere accentate e gli
  utenti GitHub con il trattino, come nell'app. Il fuso orario scelto nell'app non cambia più
  salvando le preferenze dal sito.
- Smettere di seguire un progetto di cui si fa parte toglie sia dai membri sia da chi lo segue.
- App: i post e i commenti di chi è nella tua blacklist non compaiono più nemmeno nei profili e nei
  progetti, e non sono contati. Eliminare un commento elimina anche la sua notifica.

### English

- Scrolling the posts with a hashtag, or the results of a search, no longer skips or repeats posts.
- Searching a hashtag in a profile or in a project shows only the posts of that profile or project.
- The profile accepts the addresses of x.com, the websites with accented letters and the GitHub
  users with a hyphen too, as the app does. The time zone chosen in the app no longer changes when
  you save the preferences on the website.
- Unfollowing a project you are a member of removes you both from its members and its followers.
- App: the posts and the comments of who is in your blacklist are no longer shown in the profiles and
  in the projects either, nor counted. Deleting a comment deletes its notification too.

## 1.4.1 - 2026-12-25

### Italiano

- Sicurezza: cambiare la password disconnette l'app e le altre applicazioni collegate, e annulla un
  cambio di indirizzo email non ancora confermato.
- Sicurezza: dopo troppe password sbagliate, l'accesso va riprovato più tardi.
- I progetti invisibili non compaiono più nella lista dei progetti, nella ricerca e nei profili di
  chi ne fa parte, tranne che per chi è nel progetto.
- I segnalibri non mostrano più i post dei progetti che non puoi più vedere, e la ricerca nei
  segnalibri trova anche i testi con virgolette e simboli.
- Non si può più aggiungere testo al proprio ultimo commento in un post chiuso.
- La condivisione di un link crea di nuovo un post con l'immagine o il video.

### English

- Security: changing the password logs out the app and the other connected applications, and cancels
  a change of email address not confirmed yet.
- Security: after too many wrong passwords, you have to log in later.
- The invisible projects are no longer in the list of projects, in the search and in the profiles of
  their members, except for who is in the project.
- The bookmarks no longer show the posts of the projects you can no longer see, and their search
  finds the texts with quotes and symbols too.
- It's no longer possible to add text to your last comment on a closed post.
- Sharing a link creates a post with its image or video again.

## 1.4.0 - 2026-12-25

### Italiano

- Le reazioni nel testo: `:nome:` in un post, in un commento o in un messaggio privato diventa
  l'immagine della reazione. Scrivi `:` e due lettere per sceglierla.
- Le notifiche delle reazioni: una per ogni utente che reagisce a un tuo post, commento o messaggio
  privato, anche se aggiunge più reazioni.
- Le notifiche dei voti: ogni 5 voti ricevuti da un tuo post o commento.
- Chi ha votato: premi sul numero dei voti di un post o di un commento.
- Nella home, gli utenti in linea che segui si aggiornano da soli, senza ricaricare la pagina.
- Si vede se un utente è in linea dal computer, dal telefono o dal tablet, o da entrambi: nella home
  e nel suo profilo. Chi sceglie di apparire non in linea non mostra nemmeno questo.
- Chi lascia il sito risulta non in linea dopo 2 minuti, non più dopo 5.
- La lista degli utenti: solo quelli in linea o quelli che segui, in ordine di nome, di ultima visita
  o di registrazione, e la ricerca per nome.
- Gli utenti cancellati e quelli bannati sono divisi in pagine. I segnalibri dei progetti cambiano
  pagina senza passare a quelli dei profili, e la ricerca nei segnalibri cerca nel testo dei post.

### English

- Reactions in the text: `:name:` in a post, a comment or a private message becomes the image of the
  reaction. Type `:` and two letters to choose it.
- Notifications of the reactions: one for each user who reacts to a post, a comment or a private
  message of yours, even if they add more than one.
- Notifications of the votes: every 5 votes a post or a comment of yours receives.
- Who voted: press the number of votes of a post or of a comment.
- In the home page, the online users you follow update on their own, without reloading the page.
- You see whether a user is online on a computer, on a phone or tablet, or on both: in the home page
  and in their profile. Who chooses to appear offline does not show this either.
- Who leaves the site appears offline after 2 minutes, no longer after 5.
- The users list: only the ones online or the ones you follow, by name, by last visit or by
  registration, and the search by name.
- The deleted and the banned users are split into pages. The bookmarks of the projects change page
  without going to the ones of the profiles, and the search in the bookmarks looks in the posts.

## 1.3.0 - 2026-12-24

### Italiano

- Le reazioni: ai post, ai commenti e ai messaggi privati si può reagire con delle piccole
  animazioni, anche più di una per messaggio. Passando su una reazione si vede chi l'ha messa.
- Anche i messaggi privati si possono votare: voti e reazioni li vedete solo voi due.
- Chi ha almeno 1000 commenti può caricare le proprie immagini, anche animate, come reazioni, dal
  selettore delle reazioni: diventano disponibili per tutti.

### English

- Reactions: you can react to posts, comments and private messages with small animations, more
  than one for each message. Hover a reaction to see who added it.
- Private messages can be voted too: only the two of you see the votes and the reactions.
- With at least 1000 comments you can upload your own images, animated or not, as reactions, from
  the reaction picker: everyone can use them.

## 1.2.0 - 2026-12-24

### Italiano

- L'immagine del profilo si carica direttamente su NERDZ: dal tuo profilo, con la matita
  sull'immagine, o da Preferenze → Profilo. Chi non ne imposta una continua ad avere quella di
  Gravatar; chi la rimuove ha quella predefinita.
- Nella home, nelle bacheche e nei commenti il player dei file video si ingrandisce quando lo
  fai partire, e prima di partire ha le proporzioni giuste.

### English

- Your profile picture is uploaded right on NERDZ: from your profile, with the pencil on the
  picture, or from Settings → Profile. If you don't set one, you keep the one of Gravatar; if you
  remove it, you get the default one.
- In the home, on the boards and in the comments, the player of the video files becomes larger
  when you play it, and has the right proportions before that.

## 1.1.0 - 2026-12-24

### Italiano

- La versione e il commit in esecuzione si vedono anche nelle colonne laterali della home,
  della ricerca e dei profili, dove lo scroll infinito nasconde il footer.
- Un tag `[quote=…|u]` scritto dentro del codice (tra backtick o in un blocco) resta com'è,
  invece di diventare la citazione del commento.
- Ogni tanto arriveranno via email gli annunci di NERDZ. Ogni email ha il link per non
  riceverli più, e nelle preferenze dell'account (**Annunci via email**) puoi disattivarli o
  riattivarli.
- Il link a un file video (`.mp4`, `.m4v`, `.webm` o `.mov`, in https) di qualsiasi sito, da
  solo sulla sua riga, diventa un player. Il video si carica solo quando lo fai partire.

### English

- The version and the commit that run show in the side columns of the home, the search and
  the profiles too, where the infinite scroll hides the footer.
- A `[quote=…|u]` tag written in code (between backticks or in a block) stays as it is, instead
  of becoming the quote of the comment.
- NERDZ announcements will now and then arrive by email. Every email has a link to stop
  receiving them, and in the account preferences (**Announcements by email**) you can turn them
  off or on again.
- A link to a video file (`.mp4`, `.m4v`, `.webm` or `.mov`, over https) of any site, alone on
  its line, becomes a player. The video loads only when you play it.

## 1.0.0 - 2026-12-23

### Italiano

- Prima versione numerata: il footer mostra la versione e il commit in esecuzione, e ogni
  nuova versione verrà annunciata qui.
- Immagini e video: caricali dal pulsante dell'editor, incollandoli (ctrl+v) o trascinandoli
  nel testo, in post, commenti e messaggi privati. Vengono salvati su i.nerdz.eu senza i
  metadati (posizione, fotocamera, date); i video si guardano direttamente nella pagina.
  Finché un caricamento è in corso il messaggio non parte.
- Nel profilo c'è la scheda **Media**: le immagini e i video dei post e dei commenti che puoi
  leggere. Nel tuo profilo ci sono tutti i tuoi file, e puoi eliminarli uno a uno.
- La ricerca trova anche i commenti.
- I messaggi si scrivono in Markdown, con alcuni tag BBCode che restano.
- Notifiche in tempo reale, anche push nel browser.
- Per cambiare password o email, o eliminare l'account, serve la password attuale; le nuove
  email vanno confermate e il recupero della password arriva per email.
- Tante correzioni di sicurezza e di bug, e l'accessibilità del tema black.

### English

- First numbered version: the footer shows the version and the commit that run, and every new
  version will be announced here.
- Images and videos: upload them with the editor's button, by pasting (ctrl+v) or by dropping
  them in the text, in posts, comments and private messages. They are stored on i.nerdz.eu
  without their metadata (location, camera, dates); videos play right in the page. A message
  is not sent while one of its uploads is in progress.
- Profiles have a **Media** tab: the images and videos of the posts and comments you can read.
  Yours shows all of your files, and lets you delete them one by one.
- Search finds comments too.
- Messages are written in Markdown, with some BBCode tags that remain.
- Live notifications, browser push notifications too.
- Changing the password or the email, or deleting the account, needs the current password;
  new email addresses must be confirmed, and password resets come by email.
- Many security and bug fixes, and the accessibility of the black theme.
