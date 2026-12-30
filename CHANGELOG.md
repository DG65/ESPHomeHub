# Changelog

## 0.10.0 (31.12.2026)

- Neu ab Symcon 9.1: Einrichtungsassistent für den Sprachassistenten (Knopf im Panel „Sprachassistent“). Vier Seiten: Gerät (mit Hinweis auf Home Assistant), Piper, Whisper, Zusammenfassung. „Weiter“ fragt den Dienst per Wyoming `describe`, ohne Sprache zu erzeugen: nicht erreichbar, vertauschte Dienste, kein Wyoming-Dienst und unbekannte Stimmen werden gemeldet. „Ohne Test weiter“ überspringt den Test, leere Adressen sind erlaubt.
- Der Assistent speichert nichts selbst, er füllt das Formular; es gilt erst nach „Änderungen übernehmen“. Er öffnet sich nie von selbst. Die Mindestversion bleibt Symcon 9.0, dort fehlt nur der Knopf.
- Geprüft im Prüfstand (Seitenskripte wie in der Konsole ausgeführt), der Piper-Test an einem echten Piper, das Whisper-Antwortformat gegen die offizielle Wyoming-Bibliothek.

## 0.9.2 (30.12.2026)

- Behoben: Auswahlen mit Zahlen als Text (z. B. „1“, „2“, „3“) sowie eigene Lüfterstufen und Voreinstellungen von Klimageräten mit Zahlennamen. Der Wert stand als Ganzzahl in der Darstellung einer Text-Variablen; Symcon 10.0 lehnt sie dann ab („Der Parameter OPTIONS.Value hat einen falschen Typ“). Vorhandene Variablen werden beim nächsten Verbinden berichtigt.
- Prüfstand: Der Wert jeder Auswahlmöglichkeit muss zum Variablentyp passen. Die Darstellungsarten des Moduls sind auf Symcon 10.0 mit Testvariablen geprüft.

## 0.9.1 (19.12.2026)

- Meldet das Gerät bei eingeschaltetem Sprachassistenten keine Aktivierungswörter (meist, weil Home Assistant ihn schon belegt), steht jetzt eine Warnung im Meldungsfenster – einmal, bis das Gerät wieder Wörter meldet. Bisher stand der Hinweis nur im Panel „Sprachassistent“.
- Debug-Ausgabe zeigt jetzt, wann der Sprachassistent abonniert bzw. abgegeben wird.
- Anlass: Forum (n1ck1355), Gerät leuchtete nach dem Aktivierungswort nur kurz rot, weil eine vergessene Home-Assistant-Instanz verbunden war.
- Prüfstand: Die alte Prüfung „keine Wörter gemeldet“ löste den leeren Fall gar nicht aus (bestand nur über einen anderen Formulartext); korrigiert.

## 0.9.0 (14.12.2026)

- Neu: Adresswechsel. Scheitert der Verbindungsaufbau, sucht die Geräte-Instanz ihr Gerät höchstens alle 5 Minuten per mDNS (DNS-SD-Instanz von Symcon, `_esphomelib._tcp`) an der MAC aus der letzten Verbindung und verbindet sich unter der gefundenen Adresse. Die Property „Adresse“ schreibt das Modul nicht; die gefundene Adresse liegt intern und gilt nur, solange die eingetragene Adresse gleich bleibt. Protokoll (Warnung) und Panel „Gerät“ nennen die neue Adresse und empfehlen eine feste Adresse im Router.
- Nur bei eingetragener IP-Adresse; Hostnamen lösen sich selbst auf. Ohne Treffer bleibt Status 203 mit „Gerät unter … nicht erreichbar. Hat sich die Adresse geändert?“.
- Anlass: Die FRITZ!Box hatte allen HomePods neue Adressen gegeben (Muster aus AirPlay-Steuerung 0.14.0).
- Die mDNS-Suche teilen sich Konfigurator und Gerät (`libs/ESPHomeHubSuche.php`).
- Geprüft im Prüfstand (simulierter Adresswechsel, Sperre 5 min, Hostname, unbekannte MAC); live nur das DNS-SD-Antwortformat, nicht mit einem echten Adresswechsel.

## 0.8.0 (08.12.2026)

- Neu: Sprachbefehle. Nach dem Aktivierungswort nimmt ESPHomeHub die Aufnahme über die verschlüsselte Verbindung an, erkennt das Sprechende (Pegel, 0,8 s Stille, höchstens 15 s), lässt einen Whisper-Dienst (Wyoming) Text daraus machen und gibt ihn an ein auswählbares Skript (`$_IPS['TEXT']`). Die Ausgabe des Skripts wird über Piper als Antwort gesprochen. Neue Variable „Erkannter Text“.
- Das Gerät bekommt den Ablauf wie von Home Assistant gemeldet (Start, Zuhören, Sprechende, Text, Antwort, Ende), damit LEDs und Töne passen.
- Geprüft byte-genau gegen aioesphomeapi und Wyoming, Spracherkennung live gegen Whisper mit von Piper gesprochenen Sätzen; an einem echten Gerät noch nicht.

## 0.7.0 (08.12.2026)

- Neu: Sprachassistent (Panel „🗣️ Sprachassistent“, nur bei Geräten mit Sprachassistent). Schalter „Sprachassistent dieses Geräts nutzen“, Standard aus, weil das Gerät ihn nur für ein Programm bedient (oft Home Assistant).
- Neu: Variable **Aktivierungswort** mit den Wörtern des Geräts; Umstellen wird vom Gerät bestätigt.
- Neu: Durchsagen `ESPH_Durchsage($id, 'Text')` über einen Piper-Dienst (Wyoming); das Gerät holt die WAV-Datei über einen WebHook (mit Schlüssel) und spielt sie ab. Knopf „Testdurchsage“.
- Sprachbefehle gehen noch nicht: Anfragen des Geräts nach dem Aktivierungswort werden abgelehnt.
- Geprüft byte-genau gegen aioesphomeapi und die Wyoming-Bibliothek, Sprachausgabe live gegen Piper, WebHook-Unterpfade live in Symcon; an einem echten Gerät mit Sprachassistent noch nicht.

## 0.6.0 (05.11.2026)

- Klimageräte: neue Variablen **Lüfter**, **Schwenken** und **Voreinstellung** (vordefinierte und eigene Modi des Geräts) sowie **Ist-Feuchte** und **Soll-Feuchte**, jeweils nur, wenn das Gerät sie meldet. Werte werden erst nach Bestätigung durch das Gerät übernommen. Passt z. B. zur Mitsubishi-Komponente MitsubishiCN105ESPHome (Lüfterstufen, Schwenkmodi); deren Lamellenstellungen sind eigene Auswahl-Entitäten und gingen schon vorher.
- Bestehende Klima-Variablen bleiben unverändert.
- Formular: feste Texte übersetzt jetzt die Symcon-Konsole selbst, das Modul übersetzt nur noch Zeilen mit eingesetzten Werten (Hinweis aus dem Store-Review).
- Geprüft byte-genau gegen aioesphomeapi und live an einem ESPHome-Thermostat im Testcontainer; an einem echten Klimagerät noch nicht.

## 0.5.0 (04.11.2026)

- Englische Oberfläche: Formulare, Meldungen, Variablennamen und Klartexte folgen der Sprache von Symcon. Quelltexte sind englisch, Deutsch steht in `locale.json`. Idents, Funktionsnamen und JSON-Schlüssel bleiben unverändert.
- README auf Englisch (`README.en.md`).
- Schon angelegte Variablen behalten ihren Namen; neue bekommen ihn in der Sprache von Symcon.

## 0.4.0 (29.10.2026)

- ESPHome-Gerät: neues Panel „🪟 Formular: Aufbau" (DG65-Formular-Konvention, SUITE.md 3a). Je Bereich (Verbindung, Gerät, Entitäten) aufgeklappt, zugeklappt oder ausgeblendet und eine Position; Knopf „Auf Standard zurücksetzen". Ausgeblendete Bereiche bleiben im Formular und verlieren nichts.
- Der Konfigurator hat nur zwei Fachpanels und bekommt das Panel nicht.

## 0.3.5 (28.10.2026)

- Panel „Rückmeldungen": Link zum ESPHomeHub-Thread im Symcon-Forum, GitHub bleibt als zweiter Weg.

## 0.3.4 (28.10.2026)

- Keine Warnung mehr im Meldungsfenster, wenn der Client Socket kurz nach dem Löschen des Geräts noch eine Statusänderung meldet.

## 0.3.3 (28.10.2026)

- Übernehmen ohne Änderung, Symcon-Start und Modul-Update bauen die Verbindung nicht mehr zwangsweise neu auf. Steht der Socket schon, beginnt nur die API-Sitzung neu; geschlossen und geöffnet wird er nur bei neuer Adresse, neuem Port oder neuem Schlüssel.

## 0.3.2 (28.10.2026)

- Zeitanfrage des Geräts mit Zeitzone und Sommerzeit-Regeln beantwortet (`parsed_timezone`, seit ESPHome 2026.9 nötig). Vorher zeigte ein Gerät die Zeitzone seines Build-Rechners, oft UTC. Funktioniert auch ohne zoneinfo-Dateien (Symcon unter Windows).

## 0.3.1 (28.10.2026)

- Über eine Hand-Adresse angelegte Geräte bekommen nach dem ersten Verbinden den Anzeigenamen des Geräts statt der IP-Adresse (ein selbst vergebener Name bleibt).
- Konfigurator: Hand-Adressen zeigen MAC, Version und Chip aus der zugehörigen Instanz.

## 0.3.0 (28.10.2026)

- Neu: ESPHome-Konfigurator. Findet ESPHome-Geräte im Netz (mDNS über Symcons DNS-SD-Instanz) und legt sie samt Client Socket in einem Schritt an.
- Zeigt je Gerät Anzeigename, Adresse, MAC, ESPHome-Version, Chip und ob ein Schlüssel nötig ist; erkennt vorhandene Instanzen an der MAC, auch nach einem IP-Wechsel.
- Adressen von Hand für Geräte, die die Suche nicht erreicht (VLAN, VPN, Docker ohne Host-Netz).

## 0.2.2 (28.10.2026)

- Darstellungen werden inhaltlich verglichen: Symcon gibt sie umgeformt zurück (ganze Zahlen ohne Nachkomma, OPTIONS neu sortiert), bisher hätte jede Neuverbindung Zahlen-, Klima- und Auswahlvariablen neu geschrieben.
- Grenzen und Schrittweiten aus dem Gerät als glatte Dezimalzahl (0,1 statt 0,100000001).

## 0.2.1 (28.10.2026)

- Knopf und Fahrbefehle aktualisieren ihre Variable bei jedem Druck, auch bei gleichem Wert — Ereignisse „bei Aktualisierung" sehen so jeden Druck.

## 0.2.0 (28.10.2026)

- Entitäten werden zu Variablen: Sensor, Binärsensor, Textsensor, Schalter, Knopf, Zahl, Auswahl, Text, Licht (an/aus, Helligkeit, Farbe, Farbtemperatur), Abdeckung/Rollladen und Ventil (Position, Öffnen/Stopp/Schließen), Lüfter (Stufe), Schloss (verriegeln, öffnen), Klima (Betriebsart, Solltemperatur, Ist-Temperatur, Tätigkeit), Ereignis.
- Schaltbare Variablen über die Visualisierung oder `RequestAction`; die Variable übernimmt den Wert mit der Rückmeldung des Geräts. Klare Fehlermeldung bei ungültigem Wert oder getrennter Verbindung.
- Darstellungen passend zur Entität (Einheit, Nachkommastellen, Grenzen, Klartext je device_class); Zeitabfrage des Geräts wird beantwortet.
- Panel „Entitäten" mit allen Entitäten und aktuellen Werten; nicht unterstützte Typen werden genannt.

## 0.1.1 (28.10.2026)

- Fehlt der Client Socket (z. B. Instanz per Skript angelegt), legt das Gerät ihn nach spätestens 30 s selbst an, benennt und verbindet ihn.
- Gerätename im ESPHome-Protokoll an der Zeichengrenze auf 31 Byte gekürzt (das Gerät schnitt sonst mitten im Umlaut ab).

## 0.1.0 (28.10.2026)

- Erste Stufe: ESPHome-Gerät über die Native API (TCP 6053) mit Client Socket als Elternteil.
- Verschlüsselung Noise_NNpsk0_25519_ChaChaPoly_SHA256 mit dem Schlüssel aus der Geräte-YAML; Geräte ohne Verschlüsselung ebenfalls.
- Geräteinfo (Name, MAC, ESPHome-Version, Modell, Hersteller), Variable „Verbunden", Lebenszeichen beantworten, Wiederverbinden nach Trennung oder 150 s Stille.
- Klare Meldung bei falschem Schlüssel und bei Gerät mit/ohne Verschlüsselung; dann keine Dauerversuche.
