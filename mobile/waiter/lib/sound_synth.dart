import 'dart:math';
import 'dart:typed_data';

/// The same cues as the web screens (resources/js/sound/cues.js), drawn here as WAV bytes:
/// no audio files, so they weigh nothing and match the cashier's sounds.
class Note {
  const Note(this.at, this.f, this.d, {this.to, this.wave, this.gain = 0.5, this.noise = false});
  final double at, f, d;
  final double? to;
  final String? wave;
  final double gain;
  final bool noise;
}

const Map<String, List<Note>> cues = {
  'scan': [Note(0, 1760, 0.07, wave: 'square', gain: 0.35)],
  'add': [Note(0, 660, 0.06, to: 990)],
  'remove': [Note(0, 620, 0.1, to: 360, gain: 0.45)],
  'tap': [Note(0, 2400, 0.015, wave: 'triangle', gain: 0.25)],
  'error': [Note(0, 196, 0.13, wave: 'square', gain: 0.4), Note(0.17, 165, 0.18, wave: 'square', gain: 0.4)],
  'warning': [Note(0, 587, 0.1, wave: 'triangle'), Note(0.14, 587, 0.1, wave: 'triangle')],
  'paid': [Note(0, 1047, 0.16, gain: 0.45), Note(0.09, 1319, 0.16, gain: 0.45), Note(0.18, 1568, 0.35)],
  'drawer': [Note(0, 140, 0.09, noise: true, gain: 0.6), Note(0.08, 2093, 0.4, gain: 0.25)],
  'notify': [Note(0, 1319, 0.25, gain: 0.45), Note(0.22, 988, 0.45, gain: 0.45)],
  'success': [Note(0, 880, 0.09, gain: 0.4), Note(0.08, 1319, 0.16, gain: 0.4)],
};

/// Timbres of the same cues: wave (null = the cue's own), pitch and loudness.
const Map<String, ({String? wave, double pitch, double gain})> themes = {
  'classic': (wave: null, pitch: 1, gain: 1),
  'soft': (wave: 'sine', pitch: 0.8, gain: 0.8),
  'digital': (wave: 'square', pitch: 1.5, gain: 0.6),
};

/// The notes of a cue in a theme (unknown cue → none, unknown theme → classic).
List<Note> notesFor(String name, [String theme = 'classic']) {
  final th = themes[theme] ?? themes['classic']!;
  return [
    for (final n in cues[name] ?? const <Note>[])
      Note(n.at, n.noise ? n.f : n.f * th.pitch, n.d,
          to: n.to == null ? null : n.to! * th.pitch,
          wave: n.noise ? 'noise' : (th.wave ?? n.wave ?? 'sine'),
          gain: min(1, n.gain * th.gain),
          noise: n.noise),
  ];
}

/// How long a cue lasts, in seconds.
double cueLength(String name, [String theme = 'classic']) => notesFor(name, theme).fold(0.0, (end, n) => max(end, n.at + n.d));

/// Loudness from the 0..100 slider, on the same curve as the web player.
double volumeGain(int volume) => pow(volume.clamp(0, 100) / 100, 2) * 0.6;

const sampleRate = 22050;

/// A cue as a 16-bit mono WAV file. [volume] is 0..100.
Uint8List renderCue(String name, {String theme = 'classic', int volume = 60}) {
  final notes = notesFor(name, theme);
  final length = ((cueLength(name, theme) + 0.03) * sampleRate).ceil();
  final mix = Float64List(notes.isEmpty ? 0 : length);
  final master = volumeGain(volume);
  final random = Random(7);
  for (final n in notes) {
    final start = (n.at * sampleRate).round();
    final count = (n.d * sampleRate).round();
    var phase = 0.0, last = 0.0;
    for (var i = 0; i < count && start + i < mix.length; i++) {
      final t = i / sampleRate;
      final f = n.to == null ? n.f : n.f * pow(n.to! / n.f, i / count);
      phase += f / sampleRate;
      final p = phase - phase.floorToDouble();
      double v;
      switch (n.wave) {
        case 'square':
          v = p < 0.5 ? 1 : -1;
        case 'triangle':
          v = 1 - 4 * (p - 0.5).abs();
        case 'sawtooth':
          v = 2 * p - 1;
        case 'noise':
          // Low-passed noise: a mechanical clunk.
          last += (random.nextDouble() * 2 - 1 - last) * min(1, n.f / sampleRate * 6);
          v = last * 2;
        default:
          v = sin(2 * pi * p);
      }
      // 5 ms attack, then an exponential fall to silence at the end of the note.
      final attack = min(1.0, t / 0.005);
      final decay = exp(-4.6 * i / count);
      mix[start + i] += v * n.gain * attack * decay;
    }
  }
  final bytes = ByteData(44 + mix.length * 2);
  void ascii(int at, String s) => s.codeUnits.asMap().forEach((i, c) => bytes.setUint8(at + i, c));
  ascii(0, 'RIFF');
  bytes.setUint32(4, 36 + mix.length * 2, Endian.little);
  ascii(8, 'WAVE');
  ascii(12, 'fmt ');
  bytes.setUint32(16, 16, Endian.little);
  bytes.setUint16(20, 1, Endian.little);
  bytes.setUint16(22, 1, Endian.little);
  bytes.setUint32(24, sampleRate, Endian.little);
  bytes.setUint32(28, sampleRate * 2, Endian.little);
  bytes.setUint16(32, 2, Endian.little);
  bytes.setUint16(34, 16, Endian.little);
  ascii(36, 'data');
  bytes.setUint32(40, mix.length * 2, Endian.little);
  for (var i = 0; i < mix.length; i++) {
    bytes.setInt16(44 + i * 2, (mix[i] * master).clamp(-1.0, 1.0) * 32767 ~/ 1, Endian.little);
  }
  return bytes.buffer.asUint8List();
}
