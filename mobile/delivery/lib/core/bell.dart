import 'dart:math';
import 'dart:typed_data';

import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/services.dart';

/// The bell of a new order, drawn as sound here: three rising strokes.
Uint8List bellWav() {
  const rate = 22050;
  const strokes = [(0.0, 784.0), (0.18, 988.0), (0.36, 1319.0)];
  final samples = Float64List((rate * 1.3).round());
  for (final (at, f) in strokes) {
    final start = (at * rate).round();
    for (var i = 0; start + i < samples.length; i++) {
      final t = i / rate, fade = exp(-t * 5) * min(1, t * 400);
      samples[start + i] += fade * (.5 * sin(2 * pi * f * t) + .2 * sin(2 * pi * f * 2.76 * t) * exp(-t * 6));
    }
  }
  final out = ByteData(44 + samples.length * 2);
  void tag(int at, String s) => [for (var i = 0; i < 4; i++) out.setUint8(at + i, s.codeUnitAt(i))];
  tag(0, 'RIFF');
  out.setUint32(4, 36 + samples.length * 2, Endian.little);
  tag(8, 'WAVE');
  tag(12, 'fmt ');
  out
    ..setUint32(16, 16, Endian.little)
    ..setUint16(20, 1, Endian.little)
    ..setUint16(22, 1, Endian.little)
    ..setUint32(24, rate, Endian.little)
    ..setUint32(28, rate * 2, Endian.little)
    ..setUint16(32, 2, Endian.little)
    ..setUint16(34, 16, Endian.little);
  tag(36, 'data');
  out.setUint32(40, samples.length * 2, Endian.little);
  for (var i = 0; i < samples.length; i++) {
    out.setInt16(44 + i * 2, (samples[i].clamp(-1.0, 1.0) * 32000).round(), Endian.little);
  }
  return out.buffer.asUint8List();
}

class Bell {
  AudioPlayer? _player;
  late final _wav = bellWav();

  Future<void> ring() async {
    HapticFeedback.vibrate();
    try {
      final player = _player ??= AudioPlayer();
      await player.stop();
      await player.play(BytesSource(_wav, mimeType: 'audio/wav'));
    } catch (_) {
      // A phone with no sound still shows the order.
    }
  }

  void dispose() => _player?.dispose();
}
