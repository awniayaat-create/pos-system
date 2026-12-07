import 'dart:typed_data';

import 'package:flutter_test/flutter_test.dart';
import 'package:nuqta_waiter/sound.dart';
import 'package:nuqta_waiter/sound_synth.dart';
import 'package:shared_preferences/shared_preferences.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('cues are drawn as 16-bit mono WAV files of the right length', () {
    final wav = renderCue('paid');
    final b = ByteData.sublistView(wav);
    expect(String.fromCharCodes(wav.sublist(0, 4)), 'RIFF');
    expect(String.fromCharCodes(wav.sublist(8, 12)), 'WAVE');
    expect(b.getUint32(24, Endian.little), sampleRate);
    expect(b.getUint16(34, Endian.little), 16);
    final samples = (wav.length - 44) ~/ 2;
    expect(samples / sampleRate, closeTo(cueLength('paid') + 0.03, 0.01));
    // Not silent, and never clipped.
    var peak = 0;
    for (var i = 44; i < wav.length; i += 2) {
      peak = b.getInt16(i, Endian.little).abs() > peak ? b.getInt16(i, Endian.little).abs() : peak;
    }
    expect(peak, greaterThan(1000));
    expect(peak, lessThan(32767));
  });

  test('the same cues and themes as the web screens', () {
    expect(cues.keys, containsAll(['scan', 'add', 'remove', 'tap', 'error', 'warning', 'paid', 'drawer', 'notify', 'success']));
    expect(notesFor('add', 'soft').first.f, closeTo(660 * 0.8, 0.001));
    expect(notesFor('add', 'digital').first.wave, 'square');
    expect(notesFor('drawer', 'digital').first.wave, 'noise');
    expect(notesFor('nope'), isEmpty);
    expect(notesFor('add', 'unknown').first.f, 660);
    expect(volumeGain(0), 0);
    expect(volumeGain(100), closeTo(0.6, 0.0001));
    // Louder slider, louder file.
    int peak(Uint8List w) {
      final b = ByteData.sublistView(w);
      var p = 0;
      for (var i = 44; i < w.length; i += 2) {
        if (b.getInt16(i, Endian.little).abs() > p) p = b.getInt16(i, Endian.little).abs();
      }
      return p;
    }

    expect(peak(renderCue('notify', volume: 90)), greaterThan(peak(renderCue('notify', volume: 30))));
  });

  test('the phone keeps its own choice over the shop defaults', () async {
    SharedPreferences.setMockInitialValues({});
    final player = SoundPlayer();
    await player.load(await SharedPreferences.getInstance());
    player.setShop({'enabled': true, 'volume': 40, 'theme': 'soft', 'keys': false});
    expect(player.prefs.value.theme, 'soft');
    expect(player.prefs.value.volume, 40);
    await player.setDevice(player.prefs.value.copyWith(volume: 80));
    player.setShop({'enabled': true, 'volume': 10, 'theme': 'digital'});
    expect(player.prefs.value.volume, 80);

    final again = SoundPlayer();
    await again.load(await SharedPreferences.getInstance());
    expect(again.prefs.value.volume, 80);
    expect(SoundPrefs.fromJson({'theme': 'loud', 'volume': 400}).theme, 'classic');
    expect(SoundPrefs.fromJson({'volume': 400}).volume, 100);
  });

  test('plays cues unless sound is off, and ignores a cue repeated within 60 ms', () async {
    SharedPreferences.setMockInitialValues({});
    final player = SoundPlayer();
    await player.load(await SharedPreferences.getInstance());
    final out = <int>[];
    player.output = (wav) async => out.add(wav.length);
    await player.play('add');
    await player.play('add');
    await player.play('notify');
    await player.play('unknown');
    expect(player.played, ['add', 'notify']);
    expect(out.length, 2);
    await player.setDevice(player.prefs.value.copyWith(enabled: false));
    await player.play('error');
    expect(player.played, ['add', 'notify']);
    expect(hapticFor('error'), HapticKind.heavy);
    expect(hapticFor('tap'), isNull);
  });
}
