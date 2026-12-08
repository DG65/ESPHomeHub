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

    /** Prüfstand-Einstieg: fn(string $host, int $port, string $anfrage, float $frist): string ersetzt die TCP-Verbindung. */
    public static $verbindung = null;

    // ------------------------------------------------------------------ ESPHome-Nachrichten

    public static function abo(bool $an): string
    {
        return ESPHomeHubProtokoll::feldBool(1, $an);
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
                throw new RuntimeException(ESPHomeHubText::t('Wyoming: unreadable event'));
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
        $antwort = self::austausch($host, $port, self::wyomingEreignis('synthesize', $daten), $frist);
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

    /** Anfrage senden und alles bis „audio-stop" (oder Verbindungsende) lesen. */
    private static function austausch(string $host, int $port, string $anfrage, float $frist): string
    {
        if (self::$verbindung !== null) {
            return (string)(self::$verbindung)($host, $port, $anfrage, $frist);
        }
        $ziel = (str_contains($host, ':') ? '[' . $host . ']' : $host) . ':' . $port;
        $s = @stream_socket_client('tcp://' . $ziel, $nr, $text, min(5.0, $frist));
        if ($s === false) {
            throw new RuntimeException(ESPHomeHubText::t('Piper at %s is not reachable (%s).', $ziel, $text));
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
                    if ($e['typ'] === 'audio-stop' || $e['typ'] === 'error') {
                        return $antwort;
                    }
                }
            }
            if (microtime(true) >= $ende) {
                throw new RuntimeException(ESPHomeHubText::t('Piper did not answer in time.'));
            }
            return $antwort;
        } finally {
            fclose($s);
        }
    }
}
