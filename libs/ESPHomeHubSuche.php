<?php

declare(strict_types=1);

// ===========================================================================
// ESPHomeHubSuche — ESPHome-Geräte im Netz über die DNS-SD-Instanz von Symcon.
//
// Genutzt vom Konfigurator (Geräteliste) und von der Geräte-Instanz, die ihr
// Gerät nach einem Adresswechsel (z. B. neue DHCP-Adresse) an der MAC aus dem
// TXT-Eintrag wiederfindet.
// ===========================================================================

final class ESPHomeHubSuche
{
    public const DNSSD = '{780B2D48-916C-4D59-AD35-5A429B2355A5}';
    public const DIENST = '_esphomelib._tcp';

    /**
     * Alle per mDNS gefundenen ESPHome-Geräte.
     * @return array<string, array> Schlüssel = MAC (ohne Trenner) bzw. Adresse:Port; leer ohne DNS-SD-Instanz
     */
    public static function geraete(): array
    {
        $gefunden = [];
        $dnssd = IPS_GetInstanceListByModuleID(self::DNSSD);
        if (count($dnssd) === 0) {
            return [];
        }
        $dienste = @ZC_QueryServiceType($dnssd[0], self::DIENST, '');
        foreach (is_array($dienste) ? $dienste : [] as $d) {
            $antwort = @ZC_QueryService($dnssd[0], (string)$d['Name'], (string)($d['Type'] ?? self::DIENST), (string)($d['Domain'] ?? 'local'));
            $a = is_array($antwort) && isset($antwort[0]) ? $antwort[0] : null;
            if ($a === null) {
                continue;
            }
            $txt = self::txt((array)($a['TXTRecords'] ?? []));
            $mac = self::macNorm((string)($txt['mac'] ?? ''));
            $g = [
                'name'        => (string)$d['Name'],
                'anzeigename' => (string)($txt['friendly_name'] ?? ''),
                'adresse'     => (string)($a['IPv4'][0] ?? rtrim((string)($a['Host'] ?? ''), '.')),
                'host'        => rtrim((string)($a['Host'] ?? ''), '.'),
                'port'        => (int)($a['Port'] ?? 6053),
                'mac'         => $mac,
                'version'     => (string)($txt['version'] ?? ''),
                'chip'        => trim((string)($txt['platform'] ?? '') . ' ' . (string)($txt['board'] ?? '')),
                'schluessel'  => isset($txt['api_encryption']),
                'projekt'     => trim((string)($txt['project_name'] ?? '') . ' ' . (string)($txt['project_version'] ?? '')),
                'quelle'      => 'mdns',
            ];
            $gefunden[$mac !== '' ? $mac : $g['adresse'] . ':' . $g['port']] = $g;
        }
        return $gefunden;
    }

    /** Gerät mit dieser MAC im Netz suchen; null, wenn nicht gefunden oder MAC unbekannt. */
    public static function nachMac(string $mac): ?array
    {
        $mac = self::macNorm($mac);
        if (strlen($mac) !== 12) {
            return null;
        }
        $g = self::geraete()[$mac] ?? null;
        return $g !== null && $g['adresse'] !== '' ? $g : null;
    }

    /** TXT-Einträge „schluessel=wert" → Feld. */
    public static function txt(array $eintraege): array
    {
        $out = [];
        foreach ($eintraege as $e) {
            $teile = explode('=', (string)$e, 2);
            $out[strtolower($teile[0])] = $teile[1] ?? '';
        }
        return $out;
    }

    public static function macNorm(string $mac): string
    {
        return strtoupper((string)preg_replace('/[^0-9a-fA-F]/', '', $mac));
    }
}
