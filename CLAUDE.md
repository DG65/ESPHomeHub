# ESPHomeHub — Hinweise für die Arbeit an diesem Repository

## Einordnung

- **Eigenständiges DG65-Modul** (wie IRHub/RoboHub/WarnHub), weder NRG-Stack noch DG65-Toolkit —
  Dietmars Entscheidung 28.10.2026. `library.json→name` = „ESPHomeHub", Repo `DG65/ESPHomeHub`.
  Übernimmt alle handwerklichen Verbund-Konventionen aus `/Users/dietmar/Nextcloud/Claude/SUITE.md`.
- **Bluetooth-Proxy wird ein eigenes Modul** (Dietmar 28.10.2026), das als Kind am ESPHome-Gerät hängt.
- Module/Präfixe: `ESPHomeHubGeraet` (ESPH, Elternteil Client Socket), `ESPHomeHubKonfigurator` (ESPHC,
  `{D3B32407-FD69-4647-8915-4DE17C9D5C07}`; nie denselben Präfix wie das Gerät, sonst „Cannot redeclare function"). Klassen/Präfixe/GUIDs eingefroren, sobald eine Instanz existiert.
- Machbarkeit und Prototyp: `../ESPHome-Machbarkeit.md`, Befund des Wegwerf-Prototyps
  `../ESPHome-Prototyp/BEFUND.md`.

## Protokoll — belegte Fakten (gemessen 28.10.2026, ESPHome 2026.10.1, Host-Plattform)

- Referenz **esphome/aioesphomeapi** (MIT). Noise byte-genau gegen `noiseprotocol` 0.3.1 geprüft
  (`.tools/fixture-noise.json`, neu erzeugen mit `.tools/fixture-erzeugen.py`).
- Verschlüsselt: Client schickt leeren Rahmen `01 00 00` + Rahmen `00`+Nachricht 1 (48 Byte). Gerät:
  ServerHello `01`+Name\0+MAC\0, dann `00`+Nachricht 2 bzw. `01`+„Handshake MAC failure".
  Danach Rahmen `01`+2 Byte Länge, Inhalt verschlüsselt: 2 Byte Typ + 2 Byte Länge + Protobuf.
- **Keine AuthenticationRequest** mehr nötig; nach HelloResponse gleich DeviceInfo usw.
- **`object_id` (Feld 1) kommt leer** → Entitäten über `key` (fixed32): Ident `e%08x` + `_x` je Teilvariable.
- Gerät pingt **fest alle 60 s**, auch wenn es laufend Zustände schickt. Nach DisconnectRequest auf
  DisconnectResponse warten, sonst „Reading failed CONNECTION_CLOSED" im Geräte-Log.
- `supported_color_modes` kommt gepackt; Floats sind 32 Bit (22,089 statt 22,1).
- `client_info` aus HelloRequest erscheint im Geräte-Log → wir senden „Symcon <Instanzname>".
- **Client Socket verbindet selbst neu** (live 28.10.2026, Symcon 9.0): Gerät weg → Status 200, Gerät wieder da → nach ~37 s von selbst 102. Die Wache stößt im Fehlerzustand alle 30 s zusätzlich an (schneller, harmlos).

## Bauweise

- `libs/ESPHomeHubSitzung.php` ist reines PHP ohne Symcon (Bytes rein, Bytes + Ereignisse raus),
  Zustand als JSON im Puffer `Sitzung`, weil Symcon das Objekt je Aufruf neu anlegt. Zugriffe unter
  Semaphore `ESPH_<id>` (Nonce-Zähler dürfen nie doppelt benutzt werden).
- Client Socket: Bytes als UTF-8-kodiertes ISO-8859-1 (Muster RoboHub). Umstellen per
  `IPS_RunScriptText` (Muster RoboHub/Tibber), Ergebnis über IM_CHANGESTATUS.
- Schlüssel bewusst als **Property** (PasswordTextBox), nicht Attribut: Attribute gehen beim
  Neu-Registrieren verloren (SUITE.md Stolperstein 5), der Schlüssel wird bei jeder Verbindung gebraucht.
  Abweichung von der Credentials-Regel (Attribut) — Dietmar am 28.10.2026 vorgelegt.
- Schlüssel-/Verschlüsselungsfehler → `Gesperrt`, Socket zu, bis zur nächsten Übernahme.

## Entitäten (0.2.0)

- `libs/ESPHomeHubEntitaeten.php`: beschreiben/variablen/zustand/befehl je Typ, rein ohne Symcon.
  `.tools/fixture-entitaeten.json` kommt aus aioesphomeapi `api_pb2` (`.tools/fixture-entitaeten.py`):
  Beschreibungen, Zustände und **Befehls-Bytes byte-gleich** zu Python. Deshalb `feldFloat` ohne 0.0 (proto3).
- Sitzung: nach DeviceInfo → ListEntities (11), nach Done (19) → SubscribeStates (20); GetTimeRequest (36)
  → GetTimeResponse (37). Variablen erst nach vollständiger Liste anlegen.
- Darstellung nur bei Abweichung neu schreiben (`variableSicherstellen`, sonst Update-Sturm) — **inhaltlich** vergleichen (`gleich()`): Symcon 9.0 gibt ganze Floats als int und OPTIONS neu serialisiert (Schlüssel sortiert, Umlaute roh) zurück; der Prüfstand bildet das in `symconUmformen()` nach, Name/Position
  eines Bestands nie überschreiben, verschwundene Entitäten nicht löschen (Archiv).
- Variable folgt der Rückmeldung (State), außer Knopf/Fahrbefehl/Schloss-Öffnen (kein State) → sofort.
- Live 28.10.2026 gegen das Host-Testgerät mit allen Typen: 15 Entitäten, 18 Befehle zurückgemeldet,
  Zeitabfrage beantwortet, Ereignis nach Knopf.

## Socket-Wechsel sparsam (0.3.3)

- **Live 28.10.2026 18:09:10: Symcon brach mit SIGABRT ab**, 2 s nach MC_UpdateModule + ESPH_Neuverbinden; im Log davor
  mehrfaches Schließen/Öffnen des Client Sockets innerhalb einer Sekunde. Ursache offen (Absturz auch schon am 25.10.,
  vor ESPHomeHub). Symcon lud beim Neustart die Einstellungen von 18:04:49, alles danach war weg.
- Seitdem: ApplyChanges vergleicht `Angewendet` (Host|Port|sha256(Schlüssel)). Unverändert + Socket aktiv → kein
  Socket-Wechsel, höchstens neue API-Sitzung. Prüfstand zählt Socket-ApplyChanges.
- Kein MC_UpdateModule bei aktiven ESPHomeHub-Instanzen im Live-System ohne Dietmars Okay.
- Zeitzone (0.3.2) bestätigt an einem mit TZ=UTC gebauten Host-Gerät: zeigt danach Ortszeit.
- Absturztest 28.10.2026 (mit Dietmars Okay, 0.3.4, Container-Gerät aktiv): MC_UpdateModule ohne neuen Commit +
  sofort ESPH_Neuverbinden → kein Absturz, Gerät/Socket bleiben 102.
- Versuch 2: echter neuer Commit (Bibliothek entladen/neu geladen, Instanzen neu erstellt, drei ESPHomeHub-Instanzen
  aktiv) + Neuverbinden → kein Absturz. Versuch 3: Client Socket 4× zu/auf + Neuverbinden (Muster von 18:09) → kein
  Absturz. Der Abbruch von 18:09 ließ sich nicht nachstellen; ESPHomeHub ist als Ursache nicht belegt.
- Die Regel „kein MC_UpdateModule bei aktiven Instanzen ohne Okay“ bleibt bis zur Klärung des Absturzberichts bestehen.

## Zeitzone (0.3.2)

- GetTimeResponse = epoch (fixed32) + `timezone` (POSIX-Text, veraltet) + `parsed_timezone` (Feld 3, sint32 ZigZag,
  DSTRule-Untermeldungen immer gesetzt). Ohne Feld 3 bleibt ein Gerät ab ESPHome 2026.9 auf der Zeitzone seines
  Build-Rechners — live gesehen am Container-Testgerät (UTC statt MEZ). `libs/ESPHomeHubZeitzone.php`, byte-gleich
  gegen aioesphomeapi (`.tools/fixture-zeitzone.py`), Ersatz ohne zoneinfo aus `DateTimeZone::getTransitions`.

## Konfigurator (0.3.0)

- DNS-SD-Instanz `{780B2D48-…}`: `ZC_QueryServiceType(id, '_esphomelib._tcp', '')` → `[{Name, Type, Domain}]`,
  `ZC_QueryService(id, Name, Type, Domain)` → `[{Name, Host, Port, TXTRecords[], IPv4[], IPv6[]}]` (Format live
  28.10.2026 an einem `_http._tcp`-Gerät gelesen; dauert ~0,5 s). Vorbild: Schnittcher/ShellyV2 ShellyConfigurator.
- ESPHome-TXT (aus `esphome/components/mdns`): `friendly_name`, `version`, `mac` (klein, ohne Trenner), `platform`,
  `board`, `network`, `api_encryption` (mit Schlüssel) bzw. `api_encryption_supported` (ohne), `project_name/_version`.
- Zuordnung vorhandener Instanzen über MAC aus `ESPH_GetDeviceInfo`, sonst Adresse+Port. Anlegen als Kette Gerät +
  Client Socket (Open false, das Gerät öffnet selbst).
- PHP-Methoden sind case-insensitiv: öffentliche `Suchen()` und private `suchen()` kollidieren („Cannot redeclare").
- **Nicht live mit einem echten ESPHome-Gerät im LAN geprüft:** im Heimnetz gibt es keins, das Host-Testgerät am Mac
  sendet sein mDNS nicht durch den VPN-Tunnel.

## Einrichtungsassistent Sprachassistent (0.10.0)

- `libs/ESPHomeHubAssistent.php` (Trait im Gerätemodul), nur ab Symcon 9.1, Regeln in SUITE.md „Einrichtungsassistent“.
  PopupAlert unter `elements` (Muster WarnHub), öffnet sich nie von selbst. Schreibt nur einfache Formularfelder.
- Test per `ESPHomeHubSprache::beschreiben()` (Wyoming `describe`). Entwurf im Attribut `WizardEntwurf`.
- `ESPH_Wizard*` sind fürs Formular da, kein Vertrag. Das Skript bleibt bewusst im Formular (SelectScript nicht per UpdateFormField).

## Adresswechsel (0.9.0)

- Attribut `Wiedergefunden` `{fuer, adresse, seit}`; `ziel()` nimmt `adresse` nur, solange `fuer` === Property Host,
  sonst Host. Socket, `GetConfigurationForParent`, Neuverbinden-Text und eigene-IP-Ermittlung nutzen `ziel()`.
  Property Host wird nie geschrieben (Store-Regel). ApplyChanges verwirft eine veraltete Fundadresse.
- `wiederfinden()` aus der Wache (Socket im Fehler oder Sitzung > 20 s nicht zustande): nur bei IP in Host, MAC aus
  Attribut `Geraet`, Sperre 5 min über Puffer `LetzteSuche`, `ESPHomeHubSuche::nachMac()`.
- Grenze: Übernimmt ein ANDERES ESPHome-Gerät ohne Schlüssel die alte IP, verbindet die Instanz mit diesem (mit Schlüssel
  scheitert es am Schlüssel, Status 201). Kein MAC-Abgleich beim Verbinden, weil ein Hardwaretausch sonst blockiert.

## Formular: Aufbau (0.4.0, SUITE.md 3a)

- Nur das ESPHome-Gerät (3 Fachpanels: `verbindung`, `geraet`, `entitaeten`); der Konfigurator hat 2 und
  bekommt es nicht. Schlüssel stabil, Überschriften frei änderbar.
- Umsetzung im Trait: `esphomehubFormular()` erkennt ein Fachpanel-Array mit Schlüsseln und wendet
  `formLayout()` an; Property `FormLayout` und `ResetFormLayout()` liegen im Gerät. Ausgeblendet =
  `visible:false`. Der „Neu"-Eintrag 0.4.0 nennt das Gerät ausdrücklich, weil der Konfigurator dieselbe
  News-Liste zeigt.
- Prüfstand Abschnitt 4c; Gegenprobe (Weglassen statt `visible:false`, ohne Sortierung) fällt durch.

## Sprache (0.5.0)

- Quelltexte englisch, Deutsch in `libs/locale.json` → `php .tools/locale-bauen.php` kopiert sie in beide Modulordner (Prüfstand
  vergleicht). Bibliotheken übersetzen über `ESPHomeHubText::t('English %s', …)`, den Übersetzer setzt jedes Modul im Konstruktor
  (`$this->Translate`). **Formular nicht selbst übersetzen** (Store-Review, SUITE.md 25, seit 0.6.0): feste `caption` bleiben englisch, die
  Konsole übersetzt sie über locale.json; selbst übersetzt werden nur Zeilen mit eingesetzten Werten und Listenwerte. Prüfstand bildet die
  Konsole mit `konsole()` nach und prüft, dass das rohe Formular englisch bleibt.
- **Kennungen bleiben deutsch:** Idents (`Verbunden`, `e…_h`), Funktionsnamen, Property-/Attribut-/Listenfeldnamen (`Adresse`!),
  JSON-Schlüssel von GetDeviceInfo/GetEntities, Aliase. Logik nie an angezeigten Text hängen. Debug-Ausgaben bleiben deutsch.
- Englische Schlüssel müssen eindeutig sein: „Open" = Öffnen (Befehl), „Opened" = Offen (Zustand); „Light" = Licht, „Bright" = Hell;
  „Dehumidify" = Entfeuchten, „Dry" = Trocken.
- Prüfstand läuft deutsch (wie Dietmars Symcon); Abschnitt 7 prüft statisch, dass jeder Text im Code in locale.json steht und kein
  deutscher Text mehr im Code ist. Englischer Lauf: `ESPHOMEHUB_SPRACHE=en php .tools/test-esphomehub.php` (deutsche Prüftexte
  schlagen dort erwartungsgemäß fehl; `ESPHOMEHUB_FORMULAR=datei.json` schreibt das Geräteformular zum Ansehen).

## Klima: Lüfter, Schwenken, Voreinstellung, Feuchte (0.6.0)

- Auftrag Dietmar 05.11.2026 (Mitsubishi-Multisplit über MitsubishiCN105ESPHome geplant). Felder aus api.proto 46.12.0:
  ListEntitiesClimate 13 fan_modes, 14 swing_modes, 15 custom_fan_modes, 16 presets, 17 custom_presets, 22–25 Feuchte, 27 feature_flags
  (8 = Ist-Feuchte, 16 = Soll-Feuchte); State 9–15; Command 12/13, 14/15, 16/17, 18/19, 20/21, 22/23.
- Teilvariablen: `_l` Lüfter (Text: Enum-Name wie `HIGH` oder eigener Modus), `_w` Schwenken (Zahl 0–3), `_p` Voreinstellung (Text),
  `_h` Ist-Feuchte, `_g` Soll-Feuchte. Nur angelegt, wenn das Gerät Optionen meldet; Reihenfolge wie vom Gerät.
- Englische Schlüssel getrennt, damit eindeutig: Akku „Battery low" (Schwach) statt „Low", Anwesenheit „Present" statt „Home";
  „Low" = Niedrig (Lüfter), „Home" = Zuhause (Voreinstellung).
- CN105: echte Lüfter-/Schwenkmodi; Lamellenstellungen sind eigene select-Entitäten (keine Doppelung). Raumtemperatur holt die
  Komponente per `homeassistant`-Sensor — das kann ESPHomeHub nicht (Umweg: template-number in der YAML).
- Live 05.11.2026 am Container-Thermostat „Klimaanlage" (test.yaml auf smarthome, Sicherung test.yaml.vor-klima): Lüfter, Schwenken,
  Voreinstellung, Ist-Feuchte bestätigt. An echtem Klimagerät noch nie.

## Sprachassistent (0.7.0, Stufen A+B der Machbarkeit Nextcloud/Claude/ESPHome-Sprachassistent-Machbarkeit.md)

- api.proto: Abo 89, Anfrage 90, Antwort 91, Durchsage 119/120, Konfiguration 121/122/123; Fähigkeiten DeviceInfo Feld 17
  (1 Assistent, 2 Lautsprecher, 4 API-Audio, 16 Durchsage). `libs/ESPHomeHubSprache.php`.
- **Das Gerät bedient Konfiguration, Aktivierungswort, Durchsage und Sprachbefehle nur für EINEN Client** (ESPHome
  voice_assistant.cpp client_subscription: der erste gewinnt; api_connection.cpp check_voice_assistant_api_connection_).
  Deshalb Property `Sprachassistent` (Standard aus). Leere Konfiguration = keine Wörter oder anderer Client (HA).
- Abo gilt je Verbindung: `sitzungVerwerfen()` setzt `abo` zurück, nach `entitaetenFertig` neu abonnieren.
- Anfrage 90 (Aktivierungswort gehört) → Antwort 91 error=true, bis Stufe C (Sprachbefehle) gebaut ist.
- Durchsage: Piper (Wyoming, JSON-Kopfzeile + data + payload, `wyomingLesen`) → WAV im Puffer (base64) → WebHook
  `/hook/esphomehub/<ID>/durchsage-<n>.wav?k=<HookSchluessel>` → AnnounceRequest. Symcon leitet Unterpfade an den Hook
  weiter (live 08.12.2026 geprüft, Präfix-Treffer). Symcon-Adresse: Property oder eigene IPv4 im /24 des Geräts.
- Live 08.12.2026: Dietmars vorhandener Piper (Container `piper`, thorsten-high, 192.168.2.7:10200) braucht 5–6 s für
  1,5 s Sprache. Echtes Gerät mit Sprachassistent: keins vorhanden (Host-Plattform hat kein Mikrofon).

## Sprachbefehle (0.8.0, Stufe C)

- Anfrage 90 start → Antwort 91 leer (Port 0 = Aufnahme über die API; Abo mit Flag API_AUDIO, wenn das Gerät Fähigkeit 4
  meldet) → Ereignisse RUN_START, STT_START. Audio 106 (Feld 1, 16 kHz, 16 Bit, mono) in Puffern `SprachTeil<n>` (hex,
  ≤ 128 KB je Teil), Sprechende `ESPHomeHubSprache::sprechende()` (Rauschen = leisester Schritt ≤ 1000, Schwelle 3×/≥ 500,
  Ende 0,8 s Stille, 8 s ohne Sprache = Fehler, höchstens 15 s) → STT_VAD_END (Gerät schließt das Mikrofon) → Timer
  `Sprache` → `SpracheVerarbeiten()`: Whisper (Wyoming transcribe) → STT_END(text) → Skript `BefehlSkript`
  (IPS_RunScriptWaitEx, $_IPS TEXT/SENDER/INSTANCE, echo = Antwort) → INTENT_START/END → TTS_START/TTS_END(url via
  Piper + WebHook) → RUN_END. Fehler: ERROR(code, message) + RUN_END. Ablauf wie HA assist_satellite.py.
- Falle (Prüfstand 08.12.): der VAD-Zustand enthielt rohe Audiobytes → json_encode scheitert still → Aufnahme brach nach dem
  ersten Stück ab. Rest jetzt hex, SetBuffer mit JSON_THROW_ON_ERROR.
- Live 08.12.2026: Piper-Sätze auf 16 kHz → Sprechende 0,6–0,8 s nach Satzende, Whisper `tiny-int8` (Container
  `whisper-test` auf smarthome, angehalten) 3,4–4,6 s, verhört sich („Wohnzmer", „Bart"). Echtes Gerät: nur Tester
  (n1ck1355, ReSpeaker XVF3800, Forum 144807). Ob 30 Audio-Nachrichten/s flüssig durch Symcon laufen: ungeprüft.

## Offen / am echten Gerät prüfen

- Kein echter ESP32/ESP8266 getestet, nur Host-Plattform auf dem Mac.
- **Live 28.10.2026 (0.1.0, Dietmars Symcon 9.0):** über die Modulverwaltung installiert, Test-Instanz gegen das
  Host-Gerät: verbunden (102), Geräteinfo, Ping beantwortet, falscher Schlüssel → 201 mit Meldung und Socket zu,
  Gerät weg → 203 + Verbunden=false, Gerät wieder da → nach ~14 s verbunden (Wache). Funde → 0.1.1:
  `RequireParent` legt bei per Skript erzeugten Instanzen keinen Socket an (jetzt die Wache), per Skript
  erzeugter Socket heißt "" (wird jetzt benannt), Gerät kürzt client_info auf 31 Byte mitten im Umlaut.
- Parallelbetrieb mit Home Assistant (mehrere Clients je Gerät).

## Prüfen vor jedem Push

`php .tools/test-esphomehub.php` (ohne Symcon, ohne Netz). Mit echten Geräten:
`ESPHOMEHUB_LIVE="host:6053:<schlüssel>,host:6054:" php .tools/test-esphomehub.php`.
Bei jedem Live-Fund den Fall dort ergänzen und per Mutation zeigen, dass die Prüfung rot wird.
