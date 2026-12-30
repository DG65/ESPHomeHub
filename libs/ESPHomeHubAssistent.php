<?php

declare(strict_types=1);

require_once __DIR__ . '/ESPHomeHubText.php';
require_once __DIR__ . '/ESPHomeHubSprache.php';

// ===========================================================================
// Einrichtungsassistent für den Sprachassistenten (0.10.0), nur ab Symcon 9.1:
// PopupAlert mit mehreren Seiten. Unter 9.0 bleibt das Panel wie bisher.
//
// Regeln (SUITE.md „Einrichtungsassistent"): feste Seitenfolge, Seitenskripte
// nur mit Variablen der eigenen Seite und allen Parametern, UpdateFormField nur
// auf einfache Felder. Der Assistent speichert nichts: er füllt das Formular,
// der Nutzer bestätigt mit „Änderungen übernehmen". Er öffnet sich nie von
// selbst, denn der Sprachassistent ist freiwillig.
// Leere Adressen sind erlaubt (Dienst nicht genutzt); schlägt ein Test fehl,
// kommt man mit „ohne Test weiter" trotzdem voran.
// Die Funktionen ESPH_Wizard* sind fürs Formular da, kein Vertrag.
// ===========================================================================

trait ESPHomeHubAssistent
{
    /** Je Eingabeseite: Feld der Seite, Schlüssel im Entwurf, Property */
    private static $WIZARD_FELDER = [
        'piper'   => [['WizPiper', 'adresse', 'PiperAdresse'], ['WizStimme', 'stimme', 'PiperStimme'], ['WizSymcon', 'symcon', 'SymconAdresse']],
        'whisper' => [['WizWhisper', 'adresse', 'WhisperAdresse'], ['WizCode', 'code', 'Sprachcode']],
    ];

    /** Mehrseitige Popups gibt es ab Symcon 9.1. */
    private function wizardVerfuegbar(): bool
    {
        return function_exists('IPS_GetKernelVersion') && version_compare((string)@IPS_GetKernelVersion(), '9.1', '>=');
    }

    private function wizardFormular(): array
    {
        $flags = $this->sprachFlags();
        $text = fn (string $feld, string $caption, string $prop) => ['type' => 'ValidationTextBox', 'name' => $feld, 'caption' => $caption, 'value' => $this->ReadPropertyString($prop)];
        $auto = $this->symconAdresse();
        $piperHinweis = $flags & ESPHomeHubSprache::KANN_DURCHSAGE
            ? 'Piper turns text into speech, for announcements and for answers to voice commands. It is a separate service (Docker container or Home Assistant add-on). Leave the address empty if you do not want this.'
            : '⚠️ This device does not support announcements. You can leave the address empty.';
        $whisperHinweis = $flags & ESPHomeHubSprache::KANN_API_AUDIO
            ? 'Whisper turns your voice command into text, your script then decides what happens. It is a separate service (Docker container or Home Assistant add-on). Leave the address empty if you do not want this.'
            : '⚠️ This device cannot send recordings over the API, voice commands are therefore not possible. You can leave the address empty.';
        $seiten = [
            [
                'name' => 'geraet', 'caption' => 'Step 1 of 4 · Device',
                'items' => [
                    ['type' => 'Label', 'caption' => 'This assistant sets up the voice assistant of the device. It only fills in the form – nothing is saved until you click "Apply changes" at the end.'],
                    ['type' => 'Label', 'caption' => $this->statuszeile($this->verbindung())],
                    ['type' => 'Label', 'caption' => '⚠️ The device serves its voice assistant to one program only. If Home Assistant is connected to it, remove the device there first (ESPHome integration), otherwise Symcon gets no wake words.'],
                ],
            ],
            [
                'name' => 'piper', 'caption' => 'Step 2 of 4 · Speech output (Piper)',
                'items' => [
                    ['type' => 'Label', 'caption' => $piperHinweis],
                    $text('WizPiper', 'Address of Piper, e.g. 192.168.1.10:10200', 'PiperAdresse'),
                    $text('WizStimme', 'Voice, e.g. de_DE-thorsten-medium', 'PiperStimme'),
                    ['type' => 'Label', 'caption' => 'Empty voice = default of the Piper service.'],
                    $text('WizSymcon', 'Address of Symcon (empty = automatic)', 'SymconAdresse'),
                    ['type' => 'Label', 'caption' => ESPHomeHubText::t('The device fetches the audio from Symcon. Detected automatically: %s. Only enter an address if this is wrong, e.g. with Docker.', $auto === '' ? '?' : $auto)],
                    ['type' => 'Label', 'caption' => '"Next" tests the connection.'],
                    ['type' => 'CheckBox', 'name' => 'WizPiperOhne', 'caption' => 'Continue without test', 'value' => false],
                ],
                'validate' => 'return ESPH_WizardPruefen($id, "piper", json_encode(["adresse" => (string)$WizPiper, "stimme" => (string)$WizStimme, "ohne" => (bool)$WizPiperOhne]));',
                'onConfirm' => 'ESPH_WizardMerken($id, "piper", json_encode(["adresse" => (string)$WizPiper, "stimme" => (string)$WizStimme, "symcon" => (string)$WizSymcon]));',
                'onUndo' => 'ESPH_WizardZurueck($id, "piper");',
            ],
            [
                'name' => 'whisper', 'caption' => 'Step 3 of 4 · Voice commands (Whisper)',
                'items' => [
                    ['type' => 'Label', 'caption' => $whisperHinweis],
                    $text('WizWhisper', 'Address of Whisper, e.g. 192.168.1.10:10300', 'WhisperAdresse'),
                    $text('WizCode', 'Language, e.g. de or en', 'Sprachcode'),
                    ['type' => 'Label', 'caption' => 'Empty language = default of the Whisper service.'],
                    ['type' => 'Label', 'caption' => '"Next" tests the connection.'],
                    ['type' => 'CheckBox', 'name' => 'WizWhisperOhne', 'caption' => 'Continue without test', 'value' => false],
                ],
                'validate' => 'return ESPH_WizardPruefen($id, "whisper", json_encode(["adresse" => (string)$WizWhisper, "code" => (string)$WizCode, "ohne" => (bool)$WizWhisperOhne]));',
                'onConfirm' => 'ESPH_WizardMerken($id, "whisper", json_encode(["adresse" => (string)$WizWhisper, "code" => (string)$WizCode]));',
                'onUndo' => 'ESPH_WizardZurueck($id, "whisper");',
            ],
            [
                'name' => 'fertig', 'caption' => 'Step 4 of 4 · Done',
                'items' => [
                    ['type' => 'Label', 'name' => 'WizZusammenfassung', 'caption' => ''],
                    ['type' => 'Label', 'caption' => '"OK" switches on the voice assistant in the form and fills in the fields. Then click "Apply changes" – only then is anything saved.'],
                    ['type' => 'Label', 'caption' => 'For voice commands, also select your script in the panel "Voice assistant".'],
                ],
                'nextPage' => -1,
                'onConfirm' => 'echo ESPH_WizardUebernehmen($id);',
            ],
        ];
        return [
            'type' => 'PopupAlert', 'name' => 'WizardPopup', 'visible' => false,
            'popup' => ['caption' => 'Setup assistant: voice assistant', 'width' => '800px', 'closeCaption' => 'Cancel', 'initialPage' => 'geraet', 'pages' => $seiten],
        ];
    }

    /** Knopf im Panel: immer ab Seite 1, alter Entwurf verworfen. */
    public function WizardOeffnen(): void
    {
        $this->WriteAttributeString('WizardEntwurf', '{}');
        $this->UpdateFormField('WizardPopup', 'popup.initialPage', 'geraet');
        $this->UpdateFormField('WizardPopup', 'visible', true);
    }

    /** Seite vor dem „Weiter" prüfen: '' = in Ordnung, sonst die Meldung (Symcon bleibt auf der Seite). */
    public function WizardPruefen(string $Seite, string $Daten): string
    {
        $d = json_decode($Daten, true) ?: [];
        if (!isset(self::$WIZARD_FELDER[$Seite])) {
            return '';
        }
        $adresse = trim((string)($d['adresse'] ?? ''));
        $test = '';
        if ($Seite === 'whisper' && !preg_match('/^([a-z]{2,3}([-_][A-Za-z]{2,8})?)?$/', trim((string)($d['code'] ?? '')))) {
            return ESPHomeHubText::t('Please enter the language as a code, e.g. de or en, or leave it empty.');
        }
        if ($adresse !== '' && empty($d['ohne'])) {
            try {
                $test = $Seite === 'piper'
                    ? $this->wizardTestPiper($adresse, trim((string)($d['stimme'] ?? '')))
                    : $this->wizardTestWhisper($adresse);
            } catch (RuntimeException $ex) {
                return $ex->getMessage() . ' ' . ESPHomeHubText::t('Tick "Continue without test" to go on anyway.');
            }
        }
        $this->wizardEntwurfSetzen($Seite . 'Test', ['adresse' => $adresse, 'text' => $test]);
        return '';
    }

    /** Werte einer Seite in den Entwurf; nach der letzten Eingabeseite die Zusammenfassung zeigen. */
    public function WizardMerken(string $Seite, string $Daten): void
    {
        if (!isset(self::$WIZARD_FELDER[$Seite])) {
            return;
        }
        $this->wizardEntwurfSetzen($Seite, array_map(fn ($w) => trim((string)$w), json_decode($Daten, true) ?: []));
        if ($Seite === 'whisper') {
            $this->UpdateFormField('WizZusammenfassung', 'caption', $this->wizardZusammenfassung());
        }
    }

    /** „Zurück": Symcon zeigt die Seite aus der Vorlage, die gemerkten Werte wieder einsetzen. */
    public function WizardZurueck(string $Seite): void
    {
        $d = $this->wizardEntwurf()[$Seite] ?? [];
        foreach (self::$WIZARD_FELDER[$Seite] ?? [] as [$feld, $schluessel]) {
            if (isset($d[$schluessel])) {
                $this->UpdateFormField($feld, 'value', (string)$d[$schluessel]);
            }
        }
    }

    /** Letzte Seite: Entwurf ins offene Formular; gespeichert wird erst mit „Änderungen übernehmen". */
    public function WizardUebernehmen(): string
    {
        $e = $this->wizardEntwurf();
        if (!isset($e['piper'], $e['whisper'])) {
            return ESPHomeHubText::t('⚠️ Nothing to take over – please start the assistant again.');
        }
        $this->UpdateFormField('Sprachassistent', 'value', true);
        foreach (self::$WIZARD_FELDER as $seite => $felder) {
            foreach ($felder as [, $schluessel, $prop]) {
                if (isset($e[$seite][$schluessel])) {
                    $this->UpdateFormField($prop, 'value', (string)$e[$seite][$schluessel]);
                }
            }
        }
        $this->WriteAttributeString('WizardEntwurf', '{}');
        return ESPHomeHubText::t('✅ The form is filled in. Now click "Apply changes" – only then is the voice assistant set up.');
    }

    private function wizardEntwurf(): array
    {
        return json_decode($this->ReadAttributeString('WizardEntwurf'), true) ?: [];
    }

    private function wizardEntwurfSetzen(string $teil, array $werte): void
    {
        $this->WriteAttributeString('WizardEntwurf', (string)json_encode([$teil => $werte] + $this->wizardEntwurf()));
    }

    private function wizardTestPiper(string $adresse, string $stimme): string
    {
        $stimmen = ESPHomeHubSprache::beschreiben($adresse, 'tts');
        if ($stimme !== '' && $stimmen !== [] && !in_array($stimme, $stimmen, true)) {
            // Beispiele in derselben Sprache (de_DE-…), sonst die ersten
            $gleich = array_filter($stimmen, fn ($s) => strncasecmp($s, $stimme, 2) === 0);
            throw new RuntimeException(ESPHomeHubText::t('Piper does not know the voice "%s". Available, for example: %s.', $stimme, implode(', ', array_slice($gleich ?: $stimmen, 0, 5))));
        }
        return ESPHomeHubText::t('Piper answers (%s voices)', count($stimmen));
    }

    private function wizardTestWhisper(string $adresse): string
    {
        $modelle = ESPHomeHubSprache::beschreiben($adresse, 'asr');
        return ESPHomeHubText::t('Whisper answers (model %s)', $modelle === [] ? '?' : implode(', ', array_slice($modelle, 0, 3)));
    }

    private function wizardZusammenfassung(): string
    {
        $e = $this->wizardEntwurf();
        $zeile = function (string $seite) use ($e): string {
            $adresse = (string)($e[$seite]['adresse'] ?? '');
            if ($adresse === '') {
                return ESPHomeHubText::t($seite === 'piper' ? '🔊 No speech output' : '🎙️ No voice commands');
            }
            $test = $e[$seite . 'Test'] ?? [];
            $ergebnis = ($test['adresse'] ?? '') === $adresse && ($test['text'] ?? '') !== '' ? '✅ ' . $test['text'] : ESPHomeHubText::t('⚠️ not tested');
            return ($seite === 'piper' ? '🔊 Piper ' : '🎙️ Whisper ') . $adresse . ' · ' . $ergebnis;
        };
        $zeilen = [$zeile('piper')];
        if (($e['piper']['adresse'] ?? '') !== '' && ($e['piper']['stimme'] ?? '') !== '') {
            $zeilen[] = ESPHomeHubText::t('Voice: %s', $e['piper']['stimme']);
        }
        $zeilen[] = $zeile('whisper');
        if (($e['whisper']['adresse'] ?? '') !== '' && ($e['whisper']['code'] ?? '') !== '') {
            $zeilen[] = ESPHomeHubText::t('Language: %s', $e['whisper']['code']);
        }
        return implode("\n", $zeilen);
    }
}
