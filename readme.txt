=== Sterea Mini-Ședințe ===
Requires at least: 6.0
Requires PHP: 7.4
Stable tag: 1.10.0
License: GPLv2 or later

Rezervări pentru mini-ședințe foto, pe evenimente cu date fixe.

== Ce face ==

* Evenimente (ex. „Toamna la fermă”, „Ședințe foto de Crăciun”) cu imagine, descriere, locație, zile și intervale orare.
* Sloturi generate automat: durată + pauză (ex. 30 + 10 min → 10:00, 10:40, 11:20…).
* Pachete la alegere, cu preț și descriere (ex. ședință 30 min / ședință + album).
* Calendar vizual de disponibilitate: click pe zile, „Adaugă interval de zile” (de la–până la, zile din săptămână, ore), ore blocate manual, zile libere globale.
* Cupoane de reducere: procent sau sumă fixă, pe evenimente/pachete, limită totală și per client, perioadă, doar pentru anumiți clienți (după email).
* Carduri cadou, direct din formularul de rezervare („Oferă cadou o ședință foto”): cardul personalizat (JPG + PDF, cu cod unic și cod de bare) pleacă pe email după confirmarea plății sau imediat, către cumpărător și, opțional, către destinatar, la data aleasă. Codul se folosește la rezervare, în câmpul de cod; rezervarea anulată eliberează cardul. Imaginea-model a cardului se poate pune în orice pagină cu [sterea_mini_card_model].
* Google Calendar: fiecare rezervare apare automat în calendarul ales (nume, telefon, email, pachet, observații), verde = confirmată, galben = în așteptare; se mută odată cu rezervarea și dispare la anulare.
* Dashboard: rezervări confirmate / în așteptare, ore libere, grad de ocupare, încasări estimate, ocuparea pe zile, următoarele rezervări.
* Formular pe site: pachet → zi → oră → date client. Fără plată online.
* O oră nu poate fi rezervată de două ori (blocare la nivel de bază de date).
* Emailuri: confirmare către client (cu „Adaugă în calendar” și link de anulare), notificare către voi, reamintire cu o zi înainte.
* La fiecare rezervare, pentru fotograf: „Adaugă în Google Calendar” (ședința vine completată cu numele, telefonul, emailul, câte persoane vin, pachetul și observațiile) și „Trimite confirmarea pe WhatsApp” (se deschide WhatsApp la client cu mesajul gata scris). Sunt în emailul de rezervare nouă (deci și în copia de pe Telegram), în pagina rezervării, în lista de rezervări, în „Programul zilei” și în Dashboard.
* Clientul își poate anula singur rezervarea; ora se eliberează automat. Opțional, o poate și muta singur pe altă oră liberă (Setări → „Schimbarea orei de către client”).
* Listă de așteptare, opțională: la un eveniment complet, vizitatorul își lasă emailul și e anunțat când se eliberează o oră (Setări → „Listă de așteptare”).
* Cereri GDPR: rezervările, cardurile cadou și înscrierile unui client intră în Unelte → Exportă / Șterge datele personale.
* Rezervări adăugate manual (telefonic), confirmare manuală opțională.
* „Programul zilei”: lista clienților pe ore, gata de printat, plus „Descarcă PDF” (ziua sau toate zilele).
* Lista „Rezervări”: butoane „Descarcă PDF” și „Descarcă Excel” (.xlsx), cu filtrele active.
* Două site-uri: rezervările se salvează pe site-ul principal (fotograful), iar al doilea site (lipovenesc.ro) afișează același program și trimite rezervările acolo.

== Instalare ==

1. Site principal: Module → Adaugă modul → Încarcă modul → sterea-mini.zip → Activează. Update-urile vin apoi automat din GitHub.
2. Mini-ședințe → Setări: emailuri de notificare, telefon, informații utile. La „Emailuri”, completează „Adresa expeditorului” cu o căsuță reală de pe domeniu (ex. marianst@mariansterea.ro) și apasă „Trimite un email de test”.
3. Mini-ședințe → Adaugă eveniment. Puneți [sterea_mini] într-o pagină.
4. Al doilea site: instalați același plugin, în Setări alegeți „Afișare de pe alt site” și completați adresa site-ului principal. Puneți [sterea_mini] într-o pagină.

== Google Calendar: configurare (o singură dată, ~10 minute) ==

1. În Google Calendar (pe calculator): lângă „Alte calendare” apasă „+” → „Creează un calendar nou” → numele „Ședințe foto” → Creează. Dă-i o culoare din meniul calendarului (ex. auriu).
2. Mergi la https://console.cloud.google.com/ (cu contul tău Google) → creează un proiect (ex. „sterea-mini”).
3. „APIs & Services” → „Enable APIs and services” → caută „Google Calendar API” → Enable.
4. „IAM & Admin” → „Service accounts” → „Create service account” → nume „sterea-mini” → Create → Done.
5. Deschide contul de serviciu → tab „Keys” → „Add key” → „Create new key” → JSON → se descarcă un fișier .json. Copiază adresa lui de email (…@….iam.gserviceaccount.com).
6. Înapoi în Google Calendar: calendarul „Ședințe foto” → „Setări și partajare” → „Partajează cu anumite persoane” → Adaugă adresa contului de serviciu, cu „Efectuează modificări la evenimente”.
7. Tot acolo, jos, la „Integrează calendarul”, copiază „ID calendar”.
8. WordPress → Mini-ședințe → Setări → Google Calendar: bifează sincronizarea, lipește ID-ul calendarului și conținutul fișierului .json → Salvează → „Testează conexiunea” → „Pune în calendar rezervările viitoare”.

== Carduri cadou ==

1. Mini-ședințe → Setări → Carduri cadou: bifează „Arată opțiunea «Oferă cadou» în formularul de rezervare”, alege când pleacă cardul (după confirmarea plății sau imediat), scrie instrucțiunile de plată și pagina de rezervare.
2. În formularul de rezervare apare, la primul pas, alegerea „Rezerv pentru noi” / „Oferă cadou o ședință foto de Crăciun”. Pentru o pagină dedicată: [sterea_mini cadou="1"] sau [sterea_mini_card_cadou]. Pe al doilea site (lipovenesc.ro) merge la fel: comanda ajunge pe site-ul principal, care decide dacă opțiunea apare și cum pleacă cardul.
   Se pot oferi doar pachetele cu preț, la evenimentele deschise care mai au zile în program (chiar dacă orele sunt ocupate).
   Imaginea-model a cardului (date de exemplu) pentru pagini și articole: [sterea_mini_card_model stil="craciun"] sau stil="negru"; opțional link="https://…" (imaginea devine link), latime="500" (lățime maximă în px) și alt="…".
3. Comenzile apar în Mini-ședințe → Carduri cadou. Varianta „după plată”: „Marchează plătit și trimite”. Varianta „imediat”: cardul pleacă la comandă, tu apeși „Am primit plata” când intră banii. Cardul se generează din șablonul din assets/img (Crăciun = verde, restul = negru) și pleacă pe email cu PDF atașat.
4. Destinatarul rezervă normal și scrie codul (ex. MS-2611-K7PQ) la pasul „Confirmare”; valoarea se scade. Cardul devine „Folosit”; dacă rezervarea se anulează, redevine valabil.
5. Carduri vândute direct (cash, la studio): „Adaugă card cadou”, completezi, pui status „Plătit, valabil”, salvezi, apoi „Regenerează fișierele” și „Retrimite”.
Are nevoie de extensia PHP GD cu suport TrueType (prezentă pe majoritatea hostingurilor).

== Istoric versiuni ==

= 1.10.0 (2026-12-24) =
Carduri cadou și coduri (corecturi):
* Un card folosit integral se poate folosi din nou dacă rezervarea e anulată sau ștearsă. Înainte rămânea „Folosit”, deși banii erau pe el. Cardurile rămase așa din versiunile vechi apar în Dashboard, la „Carduri cadou de verificat”: tu alegi dacă le reactivezi.
* Un cod scris fără „Aplică” nu mai e ignorat: la „Trimite rezervarea” se aplică, iar clientul vede noul total înainte să trimită.
* Dacă schimbi prețul unui pachet în timp ce clientul completează, el vede noul preț înainte să rezerve.
Rezervări și program (corecturi):
* O rezervare mutată la o oră din afara programului (ex. 10:55) ocupă acum și orele peste care se suprapune. Înainte, acestea puteau fi rezervate de altcineva.
* O rezervare anulată nu mai poate fi reactivată sau scoasă din coș peste rezervarea altui client, nici dacă ședințele doar se suprapun.
* Dacă un client își mută sau anulează rezervarea cât timp o ai deschisă, salvarea ta nu îi mai dă schimbarea înapoi.
* „Programul zilei”, PDF-ul și Dashboard-ul arată și rezervările de la ore sau din zile care nu sunt în program. Înainte lipseau din listă.
* Zilele libere anuale care trec peste Anul Nou (ex. 24 decembrie – 2 ianuarie) sunt respectate în ambii ani.
* Zilele unui eveniment nu se mai pierd la salvare dacă pagina nu s-a încărcat complet.
* Limita de rezervări active recunoaște același telefon scris diferit (0722…, +40722…).
* Evenimentele, cupoanele, rezervările și cardurile cadou: doar Editor și Administrator (înainte, și un Autor putea crea cupoane).
Emailuri și Google Calendar:
* Reamintirea care nu a putut fi trimisă se reîncearcă din oră în oră până la ședință și apare în Dashboard.
* Emailurile unei rezervări pleacă și dacă serverul s-a oprit imediat după salvare (la următoarea rulare orară).
* Clientul primește email când o rezervare anulată e reactivată și, dacă lași bifa, când îi schimbi data din pagina rezervării.
* Dacă Google Calendar nu răspunde, rezervarea ajunge în calendar mai târziu, automat, fără dubluri. În Setări se vede câte modificări așteaptă.
* Link nou pentru calendarul de pe iPhone și Outlook, în emailuri și după rezervare.
Formularul:
* Dacă se întrerupe conexiunea după „Trimite rezervarea”, clientul poate apăsa din nou fără să facă două rezervări. Dacă între timp a schimbat ceva, află ce s-a înregistrat de fapt.
* Formularul nu mai rămâne gol dacă ora aleasă e luată de altcineva în timp ce clientul își scrie datele.
* Mesaje clare când serverul nu răspunde și buton „Încearcă din nou”.
* Greșelile de completare și codurile greșite nu mai consumă limita de rezervări pe oră.
* Dacă schimbi pachetele în timp ce clientul completează, el alege din nou, nu rezervă alt pachet decât a văzut.
* Se poate folosi doar cu tastatura și cu cititoare de ecran. Pe iPhone, pagina nu se mai mărește la atingerea unui câmp.
Opțiuni noi, oprite implicit (Setări → Rezervări și emailuri):
* „Schimbarea orei de către client”: clientul își mută singur rezervarea pe altă oră liberă, din linkul primit pe email, de cel mult 2 ori și până la termenul evenimentului.
* „Listă de așteptare”: la un eveniment complet, vizitatorii își lasă emailul și sunt anunțați când se eliberează o oră.
Altele:
* Cereri GDPR prin Unelte → Exportă / Șterge datele personale. Rezervările trecute se anonimizează (suma rămâne), cele viitoare și cardurile valabile se păstrează.
* Verificarea de versiuni noi merge și când GitHub limitează cererile de pe hosting, iar „Verifică update” spune rezultatul.
* Actualizează întâi site-ul principal, apoi site-ul secundar. Versiunile diferite funcționează împreună, dar opțiunile noi apar după ce ambele au 1.10.0.

= 1.9.12 (2026-12-02) =
* Dashboard: cardul „Rezervări” arată totalul și, pe rânduri separate, rezervările viitoare și trecute. Cardul „Total încasări” arată „De încasat” și „Încasat” tot pe rânduri separate. Ambele acoperă toate zilele.

= 1.9.11 (2026-12-02) =
* Dashboard: sumele din cardul „Total rezervări” acoperă toate zilele evenimentelor alese (și cele trecute), indiferent de perioada selectată.

= 1.9.10 (2026-12-02) =
* Dashboard: cardul „Total rezervări” arată suma tuturor rezervărilor și, dedesubt, cât a mai rămas de încasat (ședințele care urmează) și cât s-a încasat (ședințele care au avut loc).

= 1.9.9 (2026-12-02) =
* Ore suprapuse: o oră ocupată la un eveniment apare ocupată și la celelalte evenimente din aceeași zi, dacă intervalele se suprapun (ținând cont de durata fiecăruia). În admin, la mutare sau la rezervare telefonică, apare doar un avertisment.
* Rezervările online se fac pe rând (blocare la nivel de site): două cereri simultane nu mai pot folosi același card cadou, același cupon sau aceeași oră.
* Card cadou: soldul se calculează mereu din rezervările active. Reactivarea unei rezervări anulate scade din nou suma; dacă soldul nu mai ajunge, rezervarea rămâne anulată. Mai multe rezervări cu același card: anularea oricăreia îi readuce banii. La actualizare, soldurile existente se recalculează o dată.
* Cel mult 3 rezervări viitoare active pentru același email sau telefon (formularul public). Plafonul de cereri pe adresa reală a serverului e mai strict (80 pe oră în loc de 200), ca antetul site-ului secundar să nu mai poată fi folosit pentru sute de cereri; se poate mări cu filtrul stm_rate_ip_factor.
* Dezinstalarea nu mai șterge datele, decât dacă bifezi „La ștergerea pluginului, șterge și toate datele” (Setări → Dezinstalare).
* Dashboard, Programul zilei, exporturile, rezervările și cardurile cadou: doar pentru Editor și Administrator (nu Contributor sau Author).
* Cheia Google Calendar se păstrează criptată în baza de date (cu cheile secrete din wp-config.php). Cheia existentă se criptează automat la actualizare.
* Pluginul nu se mai actualizează automat; fiecare versiune nouă se instalează doar manual.
* Setări: avertisment la trimiterea „imediată” a cardului cadou.

= 1.9.8 (2026-11-27) =
* Rezervări false: fiecare rezervare făcută de pe site păstrează adresa IP a vizitatorului (rândul „Adresă IP” din pagina rezervării), cu numărul de rezervări venite de la același IP.
* Butonul „Blochează acest IP” oprește rezervările online de la acea adresă; vizitatorul vede un mesaj cu telefonul de contact. Lista și deblocarea sunt în Setări → IP-uri blocate.

= 1.9.7 (2026-11-25) =
* Dashboard: „Rezervări anulate” stă acum sub „Ocuparea pe zile”, închis (un rând pe care dai click). Se deschide singur doar când sunt anulări noi făcute de clienți.
* Fiecare rezervare anulată are linkul „Șterge”, care o mută în coș (util pentru rezervările de test).

= 1.9.6 (2026-11-25) =
* Ședințe „protocol” (prieteni, parteneri): bifă nouă în pagina rezervării, plus acțiunea „Protocol” în lista „Rezervări” și în Dashboard. Ora rămâne ocupată în calendar, dar ședința nu se adună la „Încasări estimate”, la valorile din „Programul zilei” și apare cu 0 lei în export.
* Rezervările protocol au eticheta „Protocol” în locul prețului, iar emailurile către client nu mai arată prețul.

= 1.9.5 (2026-11-25) =
* Dashboard: panou „Rezervări anulate”, cu rânduri roșii, cine a anulat (clientul sau tu) și când. Anulările făcute de clienți și nevăzute încă apar sus și se numără în bulina de pe meniu.
* Buton WhatsApp și la rezervările anulate, cu un mesaj gata scris despre anulare.
* Lista „Rezervări”: rândurile anulate sunt colorate și arată cine a anulat și când.

= 1.9.4 (2026-11-24) =
* Reparat „Cannot load stm-dashboard”: după „Purge All” (LiteSpeed Cache) din Dashboard, pagina nu se mai încărca. Dashboard, Programul zilei și Setări se deschid acum mereu la adresa lor corectă.

= 1.9.3 (2026-11-20) =
* Calendarul din eveniment: lunile nu se mai suprapun, iar eticheta „N rez.” stă sub ore, nu peste numărul zilei.

= 1.9.2 (2026-11-16) =
* Reprogramare manuală, și pentru ședințe trecute: în Dashboard apare lista „Rezervări trecute” (perioada „Trecut” sau linkul „Rezervări trecute (reprogramare)”), cu „Schimbă data”. În lista „Rezervări”, fiecare rând are acțiunea „Schimbă data”.
* „Schimbă data” acceptă acum și o dată și oră scrise de mână (orice zi, și în afara programului evenimentului), pe lângă orele libere din program.
* Google Calendar: titlul ședinței este „ora Nume client – nume scurt eveniment” (ex. „10:30 Maria Popescu – Ședință Crăciun”), atât la sincronizarea automată, cât și la butonul „Adaugă în Google Calendar”. Numele scurt se scrie în eveniment, la „Nume scurt (în Calendar)”.

= 1.9.1 (2026-11-14) =
* Dashboard: coloană nouă „Rezervat la” în „Următoarele rezervări”, cu data și ora la care clientul a făcut rezervarea.

= 1.9.0 (2026-11-14) =
* Rezervări noi: pe meniul „Mini-ședințe” apare o bulină cu numărul rezervărilor noi venite de pe site (1, 2, 3…). Dashboardul le listează sus, la „Rezervări noi”, și le marchează cu „Nouă”; după ce le-ai văzut (în Dashboard, în listă sau în pagina rezervării), bulina dispare.
* Coș: lista „Rezervări” are mereu tabul „Coș (rezervări șterse)”, cu toate rezervările șterse, și cele trecute. De acolo se pot restaura sau șterge definitiv. O rezervare restaurată revine cu ora ei (dacă e încă liberă) și reapare în Google Calendar. Link către coș și din Dashboard.
* „Schimbă data” în Dashboard, la „Următoarele rezervări”: alegi una dintre orele libere ale evenimentului și rezervarea se mută acolo; ora veche se eliberează, Google Calendar se actualizează, iar clientul primește (opțional) un email cu noua dată.
* Dashboardul arată următoarele 30 de rezervări (înainte 12).

= 1.8.9 (2026-11-12) =
* „Afișare de pe alt site”: opțiune nouă „Browserul vizitatorului cere programul direct de la site-ul principal”. Ocolește serverul site-ului secundar când hostingul site-ului principal blochează cererile server-la-server (formularul rămânea pe „Se încarcă programul…”). Rezervarea trimite „Rezervat de pe” și în acest mod.
* Cache-ul de pagini (WP Rocket, LiteSpeed) se golește când se schimbă rolul site-ului sau modul de încărcare.

= 1.8.8 (2026-11-03) =
* Mesajul de WhatsApp păstrează rândurile goale dintre paragrafe, așa cum sunt scrise în Setări. Dispare doar rândul unui câmp gol (de exemplu {harta}, când evenimentul nu are hartă).

= 1.8.7 (2026-11-03) =
* Mesajul de pe WhatsApp scrie numele clientului cu majusculă, chiar dacă în formular a fost scris cu litere mici („Tatiana”, nu „tatiana”).
* Evenimentul din Google Calendar și mesajul de WhatsApp își păstrează rândurile. Înainte, textul ajungea lipit („0728646793caraenache@…”), pentru că rândurile noi se pierdeau din link.
* Și în calendar numele clientului apare cu majusculă.

= 1.8.6 (2026-11-03) =
* Butoane noi „Adaugă în Google Calendar” și „Trimite confirmarea pe WhatsApp” pentru fotograf: în emailul de rezervare nouă (și în copia de pe Telegram), în pagina rezervării (caseta „Calendar și WhatsApp”, cu mesajul care pleacă), în lista de rezervări, în „Programul zilei” și în Dashboard. Calendarul se deschide cu ședința completată (nume, telefon, email, persoane, pachet, reducere, observații), pe calculator și pe telefon.
* WhatsApp fără costuri: linkul wa.me deschide conversația cu clientul și mesajul de confirmare gata scris; textul se schimbă din Setări („Mesaj de confirmare pe WhatsApp”).

= 1.8.5 (2026-11-03) =
* Golirea automată a cache-ului după actualizare rulează după ce s-au încărcat toate modulele (wp_loaded) și nu mai poate opri pagina dacă pluginul de cache dă eroare (la 1.8.4, pe un site cu WP Rocket, prima pagină din admin după actualizare dădea eroare o singură dată).

= 1.8.4 (2026-11-03) =
* Emailurile către clienți (confirmare, reamintire, comanda cardului cadou, cardul cadou) au acum: butonul Google Maps, informațiile evenimentului (cum să se pregătească, cu cât timp înainte să vină, parcare) și contactul fotografului cu telefon și WhatsApp.
* Câmp nou la eveniment: „Informații pentru client”. Gol = textul general din Setări.
* Imaginea cardului cadou vine în email (inline), nu de pe site, deci se vede mereu; PDF-ul rămâne atașat.
* După actualizarea pluginului se golesc automat cache-ul și fișierele minificate (WP Rocket, LiteSpeed), ca formularul să ia imediat stilurile noi.

= 1.8.3 (2026-11-03) =
* Modelul cardului de sub „Oferă cadou” e acum mare, pe toată lățimea opțiunii, cu textul „Așa arată cardul cadou” dedesubt.

= 1.8.2 (2026-11-03) =
* Lista cu pașii formularului nu mai primește numerotare și spații de la temele care stilizează orice listă din conținut (ex. Divi pe lipovenesc.ro).

= 1.8.1 (2026-11-02) =
* Cardul cadou este acum în formularul de rezervare: la pasul 1, „Rezerv pentru noi” / „Oferă cadou o ședință foto de Crăciun”; pașii devin Pachet → Cardul cadou (pentru, din partea, ocazie, mesaj, email destinatar, dată) → Datele tale → Confirmare. [sterea_mini cadou="1"] pornește direct pe cadou. Formularul separat a fost scos.
* La pasul „Cardul cadou” se vede modelul cardului (Crăciun sau negru, după eveniment și ocazie), iar sub alegerea de la pasul 1 apare o miniatură. După comandă, dacă cardul pleacă imediat, pagina arată chiar cardul generat.
* Shortcode nou [sterea_mini_card_model stil="craciun|negru" link="" latime="" alt=""]: imaginea-model a cardului (WebP 1400/700 px, fără ramă, colțuri transparente), oriunde, inclusiv pe al doilea site.
* Cadoul merge și când evenimentul nu mai are ore libere („Rezerv pentru noi” apare dezactivat); nu se poate oferi pentru un eveniment închis sau încheiat. Data de trimitere către destinatar trebuie să fie în viitor și cel târziu în ultima zi cu ședințe.
* Pe card, numele lungi și mesajele lungi se scriu mai mic ca să încapă (nu mai sunt tăiate la ~18 caractere).
* Al doilea site (lipovenesc.ro): opțiunea cadou și modul de trimitere vin de pe site-ul principal; erorile ajung lângă câmpul potrivit; linkurile cardului sunt cele de pe site-ul principal; limita de comenzi se aplică pe vizitator (X-STM-Client-IP), cu un plafon pe server. Verificarea cupoanelor trimite și ea IP-ul vizitatorului.
* Cache (LiteSpeed etc.): programul și setările de cadou nu se mai păstrează în cache (no-store + semnal pentru LiteSpeed, și pe al doilea site); descărcarea cardului nu se pune în cache.
* Setare nouă: cardul pleacă după confirmarea plății sau imediat după comandă (cu detaliile de plată în același email; „Am primit plata” în listă și în pagina cardului).
* Emailuri: numele și adresa expeditorului se setează din Setări (nu mai apare „WordPress”); adresa devine și expeditorul tehnic (Return-Path), altfel releul de email al hostingului respinge mesajele cu „550 Invalid sender”. Bifă nouă: „Folosește această adresă ca expeditor pentru toate emailurile site-ului” (formulare de contact, WordPress). Buton „Trimite un email de test” (arată și eroarea) și jurnalul ultimelor 30 de emailuri.

= 1.8.0 (2026-11-02) =
* Carduri cadou: formular public [sterea_mini_card_cadou] (ședință dintr-un eveniment sau sumă liberă; pentru cine, din partea cui, ocazie, mesaj; email destinatar și dată de trimitere opționale), cod unic MS-LLAA-XXXX, instrucțiuni de plată pe email, aprobare din admin („Marchează plătit și trimite”), card generat pe server (JPG 8,5×3,5 inch la 300 dpi + PDF, cod de bare Code 128) din șablonul grafic, email către cumpărător și destinatar (imediat sau programat, prin cron), listă în admin cu statusuri (în așteptare, plătit, folosit, expirat, anulat), filtre, retrimitere și regenerare.
* Folosire la rezervare: codul cardului merge în același câmp ca un cupon („Ai un cod de reducere sau un card cadou?”); valoarea rămasă se scade, cardul devine „Folosit”, iar anularea rezervării îl face din nou valabil. Un card pe un eveniment cu date fixe expiră cel târziu în ultima zi a evenimentului.
* Setări → Carduri cadou: activare, instrucțiuni de plată, sumă minimă, valabilitate (luni), textul de pe card, pagina de rezervare, mesajul de după comandă.
* Fișierele cardurilor stau în uploads/stm-giftcards (blocat la acces direct) și se descarcă doar prin link cu token.


= 1.7.1 (2026-10-27) =
* Reparat: filtrele din Dashboard și Programul zilei dădeau „Cannot load stm-dashboard” când pagina era deschisă din meniul lateral (formularele trimit acum la adresa corectă).

= 1.7.0 (2026-10-25) =
* Sincronizare cu Google Calendar printr-un cont de serviciu: rezervare nouă → eveniment cu numele, telefonul, emailul, pachetul, reducerea și observațiile clientului; mutare / confirmare → actualizare (verde = confirmată, galben = în așteptare); anulare (de client sau din admin) → evenimentul dispare. Setări → Google Calendar, cu „Testează conexiunea” și „Pune în calendar rezervările viitoare”.

= 1.6.1 (2026-10-25) =
* Lista de evenimente: coloana „Zile” arată un rezumat (număr de zile, interval, ore), nu toate zilele.

= 1.6.0 (2026-10-25) =
* Disponibilitate: calendar vizual în eveniment (click pe zi = pornit/oprit, orele se schimbă din calendar, „la toate zilele”), „Adaugă interval de zile” cu zile din săptămână și ore; zilele libere din Setări (ex. Crăciun, și „în fiecare an”) nu apar în formular.
* Programul zilei: „Blochează” o oră liberă (dispare din formular, fără rezervare) și „+ Rezervare manuală” cu evenimentul, ziua și ora deja completate.
* Cupoane: meniu nou; cod, procent sau sumă fixă, pe anumite evenimente sau pachete, limită totală și per client, valabilitate, cupon personal (doar anumite emailuri), activ/oprit, contor folosiri. În formular: „Ai un cod de reducere?” la pasul Confirmare, cu totalul recalculat pe server. Reducerea apare în rezervare, emailuri, Programul zilei și exporturi.
* Dashboard (prima pagină din meniu): cifre cheie, ocuparea pe zile cu click către Programul zilei, următoarele rezervări, butoane rapide.
* Rezervări: butoane „Confirmă / Anulează / Reactivează” direct în listă și acțiuni în masă.

= 1.5.1 (2026-10-25) =
* Culoarea de accent implicită este auriul site-ului (#be9656); setarea veche verde se trece automat pe auriu, orice altă culoare aleasă rămâne.
* Etichetele și butoanele formularului nu mai preiau majusculele temei.

= 1.5.0 (2026-10-25) =
* Formular nou de rezervare în 4 pași (Pachet → Data și ora → Datele tale → Confirmare), cu bară laterală de progres și rezumatul alegerilor, calendar lunar și pas de confirmare înainte de trimitere.
* Ecran de succes cu „Adaugă în Google Calendar” și link către hartă.
* Scriptul formularului este exclus de la „delay/defer JS” (LiteSpeed Cache, WP Rocket): formularul se încarcă imediat, nu doar după ce vizitatorul dă scroll.
* Backend-ul, API-ul și datele rămân neschimbate; același shortcode [sterea_mini].

= 1.4.0 (2026-10-17) =
* Zilele sunt grupate pe luni, ca chip-uri compacte (3 pe rând pe telefon); lunile se pot strânge, iar prima cu locuri libere e deschisă.
* „Lista rezervărilor (PDF)” afișează doar zilele cu rezervări.
* „Descarcă Excel” și în „Programul zilei”.

= 1.3.0 (2026-10-17) =
* Update-uri automate din GitHub (github.com/mariansterea/sterea-mini): noua versiune apare în Plugins ca la orice plugin, cu „Verifică update” în rândul pluginului.

= 1.2.0 (2026-10-17) =
* „Teme” se numesc acum „Evenimente (ședințe)” peste tot în interfață (meniu, coloane, filtre, exporturi, emailuri).
* Submeniul „Re-Order” (Post Types Order) nu mai apare sub Mini-ședințe.

= 1.1.1 (2026-10-17) =
* „Lista rezervărilor (PDF)”: document compact doar cu rezervările (fără orele libere), grupat pe zile, cu totaluri; din „Programul zilei” și din lista „Rezervări”.
* Export Excel fără dependența de ZipArchive (merge pe orice hosting).

= 1.1.0 (2026-10-17) =
* Export PDF (document A4, câte o pagină pe zi, totaluri) din „Programul zilei” și din lista „Rezervări”.
* Export Excel (.xlsx) al rezervărilor din lista „Rezervări”, respectând filtrele (eveniment, status, viitoare/trecute).
* Formularul de rezervare păstrează datele completate la orice re-randare și marchează cu roșu câmpurile lipsă sau greșite.
* Delimitare cromatică: pachetele au culori proprii și indicator de selecție; „Alege ziua” și „Alege ora” sunt într-un panou separat.

= 1.0.0 =
* Prima versiune.
