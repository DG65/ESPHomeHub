# Erzeugt .tools/fixture-sprache.json: Sprachassistent-Nachrichten mit den echten Protobuf-Klassen
# aus aioesphomeapi (api_pb2, MIT) und Wyoming-Ereignisse mit der Bibliothek wyoming (MIT).
# Aufruf: python3 .tools/fixture-sprache.py   (braucht: pip install aioesphomeapi wyoming)
import io, json, os, wave
from aioesphomeapi import api_pb2 as p
from wyoming.event import write_event
from wyoming.audio import AudioStart, AudioChunk, AudioStop

h = lambda m: m.SerializeToString().hex()
W = [p.VoiceAssistantWakeWord(id="okay_nabu", wake_word="Okay Nabu", trained_languages=["en"]),
     p.VoiceAssistantWakeWord(id="hey_jarvis", wake_word="Hey Jarvis", trained_languages=["en"])]
f = {
    "quelle": "aioesphomeapi api_pb2, wyoming",
    "abo_an": h(p.SubscribeVoiceAssistantRequest(subscribe=True)),
    "abo_aus": h(p.SubscribeVoiceAssistantRequest(subscribe=False)),
    "konfig_nabu": h(p.VoiceAssistantConfigurationResponse(available_wake_words=W, active_wake_words=["okay_nabu"], max_active_wake_words=1)),
    "konfig_jarvis": h(p.VoiceAssistantConfigurationResponse(available_wake_words=W, active_wake_words=["hey_jarvis"], max_active_wake_words=1)),
    "konfig_leer": h(p.VoiceAssistantConfigurationResponse()),
    "setzen_jarvis": h(p.VoiceAssistantSetConfiguration(active_wake_words=["hey_jarvis"])),
    "durchsage": h(p.VoiceAssistantAnnounceRequest(media_id="http://192.168.2.7:3777/hook/esphomehub/10000/durchsage-1.wav?k=abc", text="Die Waschmaschine ist fertig")),
    "durchsage_url": "http://192.168.2.7:3777/hook/esphomehub/10000/durchsage-1.wav?k=abc",
    "antwort_abgelehnt": h(p.VoiceAssistantResponse(error=True)),
    "anfrage_start": h(p.VoiceAssistantRequest(start=True, flags=3, wake_word_phrase="Okay Nabu")),
    "durchsage_fertig": h(p.VoiceAssistantAnnounceFinished(success=True)),
    "geraeteinfo": h(p.DeviceInfoResponse(name="sprache", mac_address="AA:BB:CC:00:00:09", esphome_version="2026.10.1", voice_assistant_feature_flags=1 | 2 | 4 | 16)),
    "geraeteinfo_flags": 1 | 2 | 4 | 16,
}
# Sprachbefehle (0.8.0)
E = p.VoiceAssistantEventResponse
D = p.VoiceAssistantEventData
f["abo_audio"] = h(p.SubscribeVoiceAssistantRequest(subscribe=True, flags=p.VOICE_ASSISTANT_SUBSCRIBE_API_AUDIO))
f["antwort_angenommen"] = h(p.VoiceAssistantResponse(port=0, error=False))
f["e_start"] = h(E(event_type=p.VOICE_ASSISTANT_RUN_START))
f["e_stt_start"] = h(E(event_type=p.VOICE_ASSISTANT_STT_START))
f["e_sprechende"] = h(E(event_type=p.VOICE_ASSISTANT_STT_VAD_END))
f["e_stt_ende"] = h(E(event_type=p.VOICE_ASSISTANT_STT_END, data=[D(name="text", value="Schalte das Licht an")]))
f["e_absicht_start"] = h(E(event_type=p.VOICE_ASSISTANT_INTENT_START))
f["e_absicht_ende"] = h(E(event_type=p.VOICE_ASSISTANT_INTENT_END, data=[D(name="conversation_id", value=""), D(name="continue_conversation", value="0"), D(name="speech", value="Licht ist an")]))
f["e_tts_start"] = h(E(event_type=p.VOICE_ASSISTANT_TTS_START, data=[D(name="text", value="Licht ist an")]))
f["e_ende"] = h(E(event_type=p.VOICE_ASSISTANT_RUN_END))
f["e_fehler_still"] = h(E(event_type=p.VOICE_ASSISTANT_ERROR, data=[D(name="code", value="stt-no-text-recognized"), D(name="message", value="No speech detected")]))
f["audio"] = h(p.VoiceAssistantAudio(data=bytes(range(64)), end=False))
from wyoming.asr import Transcript
b = io.BytesIO()
write_event(Transcript(text="Schalte das Licht an").event(), b)
f["whisper_antwort"] = b.getvalue().hex()

# Piper-Antwort: audio-start, zwei Stücke, audio-stop
pcm1, pcm2 = bytes(range(0, 200)), bytes(range(200, 256)) + bytes(144)
b = io.BytesIO()
for e in (AudioStart(rate=22050, width=2, channels=1), AudioChunk(rate=22050, width=2, channels=1, audio=pcm1),
          AudioChunk(rate=22050, width=2, channels=1, audio=pcm2), AudioStop()):
    write_event(e.event(), b)
f["piper_antwort"] = b.getvalue().hex()
f["piper_pcm"] = (pcm1 + pcm2).hex()
w = io.BytesIO()
with wave.open(w, "wb") as wf:
    wf.setnchannels(1); wf.setsampwidth(2); wf.setframerate(22050); wf.writeframes(pcm1 + pcm2)
f["wav"] = w.getvalue().hex()
w = io.BytesIO()
with wave.open(w, "wb") as wf:
    wf.setnchannels(2); wf.setsampwidth(2); wf.setframerate(16000); wf.writeframes(pcm1 + pcm2)
f["wav_stereo"] = w.getvalue().hex()

ziel = os.path.join(os.path.dirname(os.path.abspath(__file__)), "fixture-sprache.json")
with open(ziel, "w") as d:
    json.dump(f, d, indent=1, ensure_ascii=False)
print("geschrieben:", ziel)
