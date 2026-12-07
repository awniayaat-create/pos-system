import 'dart:convert';

import 'package:audioplayers/audioplayers.dart';
import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'sound_synth.dart';

/// Sound and vibration choices: the shop's defaults (from the server), then this phone's own.
class SoundPrefs {
  const SoundPrefs({this.enabled = true, this.volume = 60, this.theme = 'classic', this.haptics = true});

  factory SoundPrefs.fromJson(Map<String, dynamic>? j, [SoundPrefs base = const SoundPrefs()]) {
    if (j == null) return base;
    final volume = j['volume'];
    return SoundPrefs(
      enabled: j['enabled'] is bool ? j['enabled'] as bool : base.enabled,
      volume: volume is num ? volume.toInt().clamp(0, 100) : base.volume,
      theme: themes.containsKey(j['theme']) ? j['theme'] as String : base.theme,
      haptics: j['haptics'] is bool ? j['haptics'] as bool : base.haptics,
    );
  }

  final bool enabled;
  final int volume;
  final String theme;
  final bool haptics;

  SoundPrefs copyWith({bool? enabled, int? volume, String? theme, bool? haptics}) =>
      SoundPrefs(enabled: enabled ?? this.enabled, volume: volume ?? this.volume, theme: theme ?? this.theme, haptics: haptics ?? this.haptics);

  Map<String, dynamic> toJson() => {'enabled': enabled, 'volume': volume, 'theme': theme, 'haptics': haptics};
}

/// The vibration that goes with a cue (none for a plain tap).
HapticKind? hapticFor(String cue) => switch (cue) {
      'error' => HapticKind.heavy,
      'warning' || 'notify' => HapticKind.medium,
      'add' || 'remove' || 'success' || 'paid' || 'scan' => HapticKind.light,
      _ => null,
    };

enum HapticKind { light, medium, heavy }

/// Plays the cues. Device choices are kept under "sound" in the phone's preferences.
class SoundPlayer {
  SoundPlayer({this.output});

  /// Where sounds go; null in tests (nothing is played, [played] still records them).
  Future<void> Function(Uint8List wav)? output;

  final ValueNotifier<SoundPrefs> prefs = ValueNotifier(const SoundPrefs());
  SoundPrefs _shop = const SoundPrefs();
  Map<String, dynamic>? _device;
  SharedPreferences? _store;
  final Map<String, Uint8List> _cache = {};
  final List<String> played = [];
  DateTime _last = DateTime(2000);
  String _lastCue = '';

  Future<void> load(SharedPreferences store) async {
    _store = store;
    final raw = store.getString('sound');
    _device = raw == null ? null : jsonDecode(raw) as Map<String, dynamic>;
    _apply();
  }

  /// The shop's defaults from GET /api/v1/pos/restaurant/waiter ("sound").
  void setShop(Map<String, dynamic>? json) {
    _shop = SoundPrefs.fromJson(json);
    _apply();
  }

  /// This phone's choice; wins over the shop's.
  Future<void> setDevice(SoundPrefs next) async {
    _device = next.toJson();
    await _store?.setString('sound', jsonEncode(_device));
    _apply();
  }

  void _apply() {
    prefs.value = SoundPrefs.fromJson(_device, _shop);
    _cache.clear();
  }

  Future<void> play(String cue) async {
    if (!cues.containsKey(cue)) return;
    final now = DateTime.now();
    // The same cue twice within 60 ms is one sound (double taps, repeated refreshes).
    if (cue == _lastCue && now.difference(_last).inMilliseconds < 60) return;
    _last = now;
    _lastCue = cue;
    final p = prefs.value;
    if (p.haptics) _vibrate(hapticFor(cue));
    if (!p.enabled || p.volume == 0) return;
    played.add(cue);
    final wav = _cache.putIfAbsent(cue, () => renderCue(cue, theme: p.theme, volume: p.volume));
    try {
      await output?.call(wav);
    } catch (_) {
      // A phone without audio output still works.
    }
  }

  void _vibrate(HapticKind? kind) {
    switch (kind) {
      case HapticKind.heavy:
        HapticFeedback.heavyImpact();
      case HapticKind.medium:
        HapticFeedback.mediumImpact();
      case HapticKind.light:
        HapticFeedback.lightImpact();
      case null:
        break;
    }
  }
}

final _players = <AudioPlayer>[];
var _next = 0;

/// A small pool of players so quick cues overlap instead of cutting each other.
Future<void> _speaker(Uint8List wav) async {
  if (_players.isEmpty) {
    for (var i = 0; i < 3; i++) {
      _players.add(AudioPlayer()..setReleaseMode(ReleaseMode.stop));
    }
    await AudioPlayer.global.setAudioContext(AudioContextConfig(focus: AudioContextConfigFocus.mixWithOthers).build());
  }
  final player = _players[_next++ % _players.length];
  await player.play(BytesSource(wav, mimeType: 'audio/wav'));
}

/// The app's player.
final SoundPlayer sounds = SoundPlayer(output: _speaker);
