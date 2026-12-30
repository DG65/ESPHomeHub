<?php

declare(strict_types=1);

require_once __DIR__ . '/ESPHomeHubText.php';
require_once __DIR__ . '/ESPHomeHubProtokoll.php';

// ===========================================================================
// Sprachassistent eines ESPHome-Geräts (api.proto, Voice Assistant) und
// Sprachausgabe über einen Wyoming-Dienst (Piper).
//
// Das Gerät bedient Aktivierungswort, Durchsage und Sprachbefehle nur für den
// EINEN Client, der den Assistenten abonniert hat (ESPHome voice_assistant.cpp,
// client_subscription: der erste gewinnt). Läuft Home Assistant parallel, hat
// meist HA ihn; dann kommt die Konfiguration leer zurück.
//
// Wyoming (OHF-Voice/wyoming): je Ereignis eine JSON-Zeile mit type,
// data_length, payload_length, danach data als JSON und die Nutzlast.
// ===========================================================================

final class ESPHomeHubSprache
{
    public const ABO = 89;                 // SubscribeVoiceAssistantRequest
    public const ANFRAGE = 90;             // VoiceAssistantRequest (Gerät → Client)
    public const ANTWORT = 91;             // VoiceAssistantResponse
    public const EREIGNIS = 92;            // VoiceAssistantEventResponse (Client → Gerät)
    public const AUDIO = 106;              // VoiceAssistantAudio
    public const DURCHSAGE = 119;          // VoiceAssistantAnnounceRequest
    public const DURCHSAGE_FERTIG = 120;   // VoiceAssistantAnnounceFinished
    public const KONFIG_ANFRAGE = 121;     // VoiceAssistantConfigurationRequest
    public const KONFIG = 122;             // VoiceAssistantConfigurationResponse
    public const KONFIG_SETZEN = 123;      // VoiceAssistantSetConfiguration

    // DeviceInfo voice_assistant_feature_flags (aioesphomeapi VoiceAssistantFeature)
    public const KANN_ASSISTENT = 1;
    public const KANN_LAUTSPRECHER = 2;
    public const KANN_API_AUDIO = 4;
    public const KANN_DURCHSAGE = 16;

    // VoiceAssistantEvent
    public const E_FEHLER = 0;
    public const E_START = 1;
    public const E_ENDE = 2;
    public const E_STT_START = 3;
    public const E_STT_ENDE = 4;
    public const E_ABSICHT_START = 5;
    public const E_ABSICHT_ENDE = 6;
    public const E_TTS_START = 7;
    public const E_TTS_ENDE = 8;
    public const E_SPRECHENDE = 12;        // STT_VAD_END: Gerät schließt das Mikrofon

    public const RATE = 16000;             // Aufnahme des Geräts: 16 kHz, 16 Bit, mono

    /** Prüfstand-Einstieg: fn(string $host, int $port, string $anfrage, float $frist): string ersetzt die TCP-Verbindung. */
    public static $verbindung = null;

    // ------------------------------------------------------------------ ESPHome-Nachrichten

    /** $audio: Aufnahme über die API statt UDP (VOICE_ASSISTANT_SUBSCRIBE_API_AUDIO). */
    public static function abo(bool $an, bool $audio = false): string
    {
        return ESPHomeHubProtokoll::feldBool(1, $an) . ($an && $audio ? ESPHomeHubProtokoll::feldZahl(2, 1) : '');
    }

    /** Anfrage annehmen: Port 0 = Aufnahme über die API. */
    public static function antwortAngenommen(): string
    {
        return '';
    }

    /** VoiceAssistantEventResponse: Typ und Daten (name => value). */
    public static function ereignis(int $typ, array $daten = []): string
    {
        $out = ESPHomeHubProtokoll::feldZahl(1, $typ);
        foreach ($daten as $name => $wert) {
            $eintrag = ESPHomeHubProtokoll::feldText(1, (string)$name) . ESPHomeHubProtokoll::feldText(2, (string)$wert);
            $out .= ESPHomeHubProtokoll::varint((2 << 3) | 2) . ESPHomeHubProtokoll::varint(strlen($eintrag)) . $eintrag;
        }
        return $out;
    }

    /** VoiceAssistantAudio: PCM (Kanal 1, aufbereitet) und Ende-Kennung. @return array{pcm: string, ende: bool} */
    public static function audio(string $daten): array
    {
        $m = ESPHomeHubProtokoll::zerlegen($daten);
        return ['pcm' => ESPHomeHubProtokoll::text($m, 1), 'ende' => ESPHomeHubProtokoll::bool($m, 2)];
    }

    // ------------------------------------------------------------------ Sprechende erkennen

    /**
     * Pegel-Erkennung in 30-ms-Schritten. Grundrauschen = leisester bisher gemessener Schritt (höchstens 1000), damit sofortiges
     * Losreden nach dem Aktivierungswort die Schwelle nicht hochzieht; Sprache ist mindestens dreimal so laut (mindestens 500).
     * Ende: nach Sprache 800 ms Stille. Abbruch: 8 s keine Sprache, höchstens 15 s Aufnahme.
     * @return array{0: array, 1: string} [Zustand, 'weiter' | 'ende' | 'stille' | 'zulang']
     */
    public static function sprechende(array $z, string $pcm): array
    {
        $z += ['rest' => '', 'ms' => 0, 'rausch' => 1000.0, 'laut' => 0, 'leise' => 0, 'sprache' => false];
        $daten = (string)hex2bin((string)$z['rest']) . $pcm;   // Rest als Hex: der Zustand muss JSON-tauglich bleiben
        $schritt = (int)(self::RATE * 0.03) * 2;
        $ergebnis = 'weiter';
        $p = 0;
        for (; $p + $schritt <= strlen($daten); $p += $schritt) {
            $werte = unpack('v*', substr($daten, $p, $schritt));
            $summe = 0.0;
            foreach ($werte as $w) {
                $w = $w >= 0x8000 ? $w - 0x10000 : $w;
                $summe += $w * $w;
            }
            $pegel = sqrt($summe / count($werte));
            $z['ms'] += 30;
            $z['rausch'] = min($z['rausch'], $pegel);
            if ($z['ms'] <= 150) {
                continue;   // Einschwingen nach dem Aktivierungswort
            }
            $schwelle = max(3 * $z['rausch'], 500.0);
            if ($pegel > $schwelle) {
                $z['laut']++;
                $z['leise'] = 0;
                if ($z['laut'] >= 3) {
                    $z['sprache'] = true;
                }
            } else {
                $z['laut'] = 0;
                $z['leise']++;
            }
            if ($z['sprache'] && $z['leise'] * 30 >= 800) {
                $ergebnis = 'ende';
            } elseif (!$z['sprache'] && $z['ms'] >= 8000) {
                $ergebnis = 'stille';
            } elseif ($z['ms'] >= 15000) {
                $ergebnis = 'zulang';
            }
            if ($ergebnis !== 'weiter') {
                $p += $schritt;
                break;
            }
        }
        $z['rest'] = bin2hex((string)substr($daten, $p));
        return [$z, $ergebnis];
    }

    /**
     * Aufnahme (16 kHz, 16 Bit, mono) über einen Wyoming-Spracherkennungsdienst (Whisper) in Text wandeln.
     * @throws RuntimeException mit nutzerlesbarem Text
     */
    public static function transkribieren(string $adresse, string $pcm, string $sprache = '', float $frist = 30.0): string
    {
        [$host, $port] = self::adresse($adresse, 10300);
        $format = ['rate' => self::RATE, 'width' => 2, 'channels' => 1];
        $anfrage = self::wyomingEreignis('transcribe', $sprache !== '' ? ['language' => $sprache] : []) . self::wyomingEreignis('audio-start', $format);
        foreach (str_split($pcm, 32000) as $stueck) {
            if ($stueck !== '') {
                $anfrage .= self::wyomingEreignis('audio-chunk', $format, $stueck);
            }
        }
        $anfrage .= self::wyomingEreignis('audio-stop');
        $antwort = self::austausch($host, $port, $anfrage, $frist, ['transcript', 'error'], 'Whisper');
        foreach (self::wyomingLesen($antwort) as $e) {
            if ($e['typ'] === 'transcript') {
                return trim((string)($e['daten']['text'] ?? ''));
            }
            if ($e['typ'] === 'error') {
                throw new RuntimeException(ESPHomeHubText::t('Whisper reports: %s', (string)($e['daten']['text'] ?? '?')));
            }
        }
        throw new RuntimeException(ESPHomeHubText::t('Whisper did not return any text.'));
    }

    /** @return array{woerter: array<string,string>, aktiv: string[], max: int} Wörter: id => Anzeigename */
    public static function konfiguration(string $daten): array
    {
        $P = ESPHomeHubProtokoll::class;
        $m = $P::zerlegen($daten);
        $woerter = [];
        foreach ($P::texte($m, 1) as $roh) {
            $w = $P::zerlegen($roh);
            $id = $P::text($w, 1);
            if ($id !== '') {
                $woerter[$id] = $P::text($w, 2) !== '' ? $P::text($w, 2) : $id;
            }
        }
        return ['woerter' => $woerter, 'aktiv' => $P::texte($m, 2), 'max' => $P::zahl($m, 3)];
    }

    /** @param string[] $ids */
    public static function konfigSetzen(array $ids): string
    {
        return implode('', array_map(fn ($id) => ESPHomeHubProtokoll::feldText(1, (string)$id), $ids));
    }

    public static function durchsage(string $url, string $text): string
    {
        return ESPHomeHubProtokoll::feldText(1, $url) . ESPHomeHubProtokoll::feldText(2, $text);
    }

    /** Antwort auf eine Anfrage, die ESPHomeHub (noch) nicht bedient: Gerät bricht ab. */
    public static function antwortAbgelehnt(): string
    {
        return ESPHomeHubProtokoll::feldBool(2, true);
    }

    /** @return array{start: bool, wort: string} */
    public static function anfrage(string $daten): array
    {
        $m = ESPHomeHubProtokoll::zerlegen($daten);
        return ['start' => ESPHomeHubProtokoll::bool($m, 1), 'wort' => ESPHomeHubProtokoll::text($m, 5)];
    }

    public static function durchsageFertig(string $daten): bool
    {
        return ESPHomeHubProtokoll::bool(ESPHomeHubProtokoll::zerlegen($daten), 1);
    }

    // ------------------------------------------------------------------ Wyoming

    public static function wyomingEreignis(string $typ, array $daten = [], string $nutzlast = ''): string
    {
        $kopf = ['type' => $typ];
        $json = $daten === [] ? '' : (string)json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== '') {
            $kopf['data_length'] = strlen($json);
        }
        if ($nutzlast !== '') {
            $kopf['payload_length'] = strlen($nutzlast);
        }
        return json_encode($kopf) . "\n" . $json . $nutzlast;
    }

    /**
     * Vollständige Ereignisse vorne aus dem Puffer lesen (Rest bleibt stehen).
     * @return array[] je ['typ', 'daten' => array, 'nutzlast' => string]
     */
    public static function wyomingLesen(string &$puffer): array
    {
        $out = [];
        while (($nl = strpos($puffer, "\n")) !== false) {
            $kopf = json_decode(substr($puffer, 0, $nl), true);
            if (!is_array($kopf) || !isset($kopf['type'])) {
                throw new UnexpectedValueException(ESPHomeHubText::t('Wyoming: unreadable event'));   // ist eine RuntimeException
            }
            $dl = (int)($kopf['data_length'] ?? 0);
            $pl = (int)($kopf['payload_length'] ?? 0);
            if (strlen($puffer) < $nl + 1 + $dl + $pl) {
                break;
            }
            $daten = is_array($kopf['data'] ?? null) ? $kopf['data'] : [];
            if ($dl > 0) {
                $daten = array_merge($daten, (array)json_decode(substr($puffer, $nl + 1, $dl), true));
            }
            $out[] = ['typ' => (string)$kopf['type'], 'daten' => $daten, 'nutzlast' => (string)substr($puffer, $nl + 1 + $dl, $pl)];
            $puffer = (string)substr($puffer, $nl + 1 + $dl + $pl);
        }
        return $out;
    }

    /**
     * Text über einen Wyoming-Sprachdienst (Piper) in Audio wandeln.
     * @return array{rate: int, breite: int, kanaele: int, pcm: string}
     * @throws RuntimeException mit nutzerlesbarem Text
     */
    public static function sprechen(string $adresse, string $text, string $stimme = '', float $frist = 15.0): array
    {
        [$host, $port] = self::adresse($adresse, 10200);
        $daten = ['text' => $text];
        if ($stimme !== '') {
            $daten['voice'] = ['name' => $stimme];
        }
        $antwort = self::austausch($host, $port, self::wyomingEreignis('synthesize', $daten), $frist, ['audio-stop', 'error'], 'Piper');
        $puffer = $antwort;
        $format = null;
        $pcm = '';
        foreach (self::wyomingLesen($puffer) as $e) {
            if ($e['typ'] === 'audio-start' || ($e['typ'] === 'audio-chunk' && $format === null)) {
                $format = [(int)($e['daten']['rate'] ?? 22050), (int)($e['daten']['width'] ?? 2), (int)($e['daten']['channels'] ?? 1)];
            }
            if ($e['typ'] === 'audio-chunk') {
                $pcm .= $e['nutzlast'];
            }
            if ($e['typ'] === 'error') {
                throw new RuntimeException(ESPHomeHubText::t('Piper reports: %s', (string)($e['daten']['text'] ?? '?')));
            }
        }
        if ($format === null || $pcm === '') {
            throw new RuntimeException(ESPHomeHubText::t('Piper did not return any audio.'));
        }
        return ['rate' => $format[0], 'breite' => $format[1], 'kanaele' => $format[2], 'pcm' => $pcm];
    }

    /**
     * Dienst nach seinen Fähigkeiten fragen (Wyoming describe → info), ohne etwas zu erzeugen.
     * @param string $art 'tts' (Piper: Namen der Stimmen) oder 'asr' (Whisper: Namen der Modelle)
     * @return string[]
     * @throws RuntimeException nicht erreichbar, kein Wyoming oder der falsche Dienst
     */
    public static function beschreiben(string $adresse, string $art, float $frist = 5.0): array
    {
        [$dienst, $standard, $liste] = $art === 'tts' ? ['Piper', 10200, 'voices'] : ['Whisper', 10300, 'models'];
        [$host, $port] = self::adresse($adresse, $standard);
        try {
            $puffer = self::austausch($host, $port, self::wyomingEreignis('describe'), $frist, ['info', 'error'], $dienst);
        } catch (UnexpectedValueException $ex) {
            $puffer = '';   // antwortet, aber nicht mit Wyoming (z. B. SSH oder eine Webseite)
        }
        foreach (self::wyomingLesen($puffer) as $e) {
            if ($e['typ'] !== 'info') {
                continue;
            }
            $programme = (array)($e['daten'][$art] ?? []);
            if ($programme === []) {
                throw new RuntimeException(ESPHomeHubText::t('A service answers at %s, but it is not %s. Are the addresses mixed up?', $host . ':' . $port, $dienst));
            }
            $namen = [];
            foreach ($programme as $p) {
                foreach ((array)($p[$liste] ?? []) as $eintrag) {
                    $namen[] = (string)($eintrag['name'] ?? '');
                }
            }
            return array_values(array_unique(array_filter($namen, fn ($n) => $n !== '')));
        }
        throw new RuntimeException(ESPHomeHubText::t('%s at %s does not answer like a Wyoming service.', $dienst, $host . ':' . $port));
    }

    /** RIFF/WAVE mit PCM-Daten. */
    public static function wav(string $pcm, int $rate, int $breite, int $kanaele): string
    {
        $block = $breite * $kanaele;
        return 'RIFF' . pack('V', 36 + strlen($pcm)) . 'WAVE'
            . 'fmt ' . pack('VvvVVvv', 16, 1, $kanaele, $rate, $rate * $block, $block, $breite * 8)
            . 'data' . pack('V', strlen($pcm)) . $pcm;
    }

    /** „host:port" bzw. „host" (Standardport); IPv6 in eckigen Klammern. @return array{0:string,1:int} */
    public static function adresse(string $adresse, int $standard): array
    {
        $adresse = trim($adresse);
        if (preg_match('/^\[(.+)\](?::(\d+))?$/', $adresse, $t)) {
            return [$t[1], isset($t[2]) ? (int)$t[2] : $standard];
        }
        if (substr_count($adresse, ':') === 1) {
            [$h, $p] = explode(':', $adresse);
            return [$h, (int)$p ?: $standard];
        }
        return [$adresse, $standard];
    }

    /** Anfrage senden und lesen, bis eines der Ende-Ereignisse kommt (oder die Verbindung endet). */
    private static function austausch(string $host, int $port, string $anfrage, float $frist, array $endeTypen, string $dienst): string
    {
        if (self::$verbindung !== null) {
            return (string)(self::$verbindung)($host, $port, $anfrage, $frist);
        }
        $ziel = (str_contains($host, ':') ? '[' . $host . ']' : $host) . ':' . $port;
        $s = @stream_socket_client('tcp://' . $ziel, $nr, $text, min(5.0, $frist));
        if ($s === false) {
            throw new RuntimeException(ESPHomeHubText::t('%s at %s is not reachable (%s).', $dienst, $ziel, $text));
        }
        try {
            stream_set_timeout($s, (int)ceil($frist));
            fwrite($s, $anfrage);
            $ende = microtime(true) + $frist;
            $antwort = '';
            $rest = '';
            while (!feof($s) && microtime(true) < $ende) {
                $stueck = fread($s, 65536);
                if ($stueck === false || ($stueck === '' && stream_get_meta_data($s)['timed_out'])) {
                    break;
                }
                $antwort .= $stueck;
                $rest .= $stueck;
                foreach (self::wyomingLesen($rest) as $e) {
                    if (in_array($e['typ'], $endeTypen, true)) {
                        return $antwort;
                    }
                }
            }
            if (microtime(true) >= $ende) {
                throw new RuntimeException(ESPHomeHubText::t('%s did not answer in time.', $dienst));
            }
            return $antwort;
        } finally {
            fclose($s);
        }
    }
}
