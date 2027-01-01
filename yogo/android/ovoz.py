"""Radar ovozlari: core/src/main/assets/radar/<til>/<tezlik>.ogg. espeak-ng va ffmpeg kerak. Ishga tushirish: python3 ovoz.py
Haqiqiy odam ovozi yozilsa, shu nomdagi fayllarni almashtirish kifoya."""
import os, subprocess, sys, tempfile

UZ = {20: 'yigirma', 30: "o'ttiz", 40: 'qirq', 50: 'ellik', 60: 'oltmish', 70: 'yetmish', 80: 'sakson', 90: "to'qson", 100: 'yuz', 110: "yuz o'n", 120: 'yuz yigirma'}
T = {  # 0: tezligi noma'lum, slow: chegaradan tez ketyapti
    'uz': ('uz', 'Diqqat! Oldinda radar.', lambda n: f'Tezlik: {UZ[n]}.', 'Tezlikni kamaytiring!'),
    'ru': ('ru', 'Внимание! Впереди радар.', lambda n: f'Ограничение {n}.', 'Снизьте скорость!'),
    'en': ('en-us', 'Attention! Speed camera ahead.', lambda n: f'Limit {n}.', 'Slow down!'),
}
OUT = os.path.join(os.path.dirname(os.path.abspath(__file__)), 'core/src/main/assets/radar')

def make(voice, text, path, tones):
    with tempfile.TemporaryDirectory() as d:
        wav = os.path.join(d, 'a.wav')
        subprocess.run(['espeak-ng', '-v', voice, '-s', '145', '-p', '45', '-a', '170', '-w', wav, text], check=True)
        beep = ''.join(f'sine=f={f}:d=0.13,volume=0.5,afade=t=out:st=0.08:d=0.05[t{i}];' for i, f in enumerate(tones))
        n = len(tones)
        graph = beep + '[0]silenceremove=start_periods=1:start_threshold=-45dB,aresample=44100,aformat=channel_layouts=mono[v];' + ''.join(f'[t{i}]' for i in range(n)) + f'[v]concat=n={n + 1}:v=0:a=1,loudnorm=I=-14:TP=-1.5,aresample=22050'
        subprocess.run(['ffmpeg', '-y', '-v', 'error', '-i', wav, '-filter_complex', graph, '-c:a', 'libvorbis', '-q:a', '0', path], check=True)

for lang, (voice, ahead, limit, slow) in T.items():
    os.makedirs(os.path.join(OUT, lang), exist_ok=True)
    for n in [0, *UZ]:
        make(voice, ahead + (' ' + limit(n) if n else ''), os.path.join(OUT, lang, f'{n}.ogg'), (880, 1175))
    make(voice, slow, os.path.join(OUT, lang, 'slow.ogg'), (1175, 1175, 1175))
    print(lang, sum(os.path.getsize(os.path.join(OUT, lang, f)) for f in os.listdir(os.path.join(OUT, lang))) // 1024, 'KB', file=sys.stderr)
