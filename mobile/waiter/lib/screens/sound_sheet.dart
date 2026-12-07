import 'package:material_ui/material_ui.dart';

import '../sound.dart';
import '../strings.dart';

/// This phone's sound and vibration: on/off, volume, style, a test button.
Future<void> showSoundSheet(BuildContext context) => showModalBottomSheet<void>(
      context: context,
      showDragHandle: true,
      builder: (_) => const SafeArea(child: SoundSettings()),
    );

class SoundSettings extends StatelessWidget {
  const SoundSettings({super.key});

  @override
  Widget build(BuildContext context) {
    return ValueListenableBuilder<SoundPrefs>(
      valueListenable: sounds.prefs,
      builder: (context, p, _) => Padding(
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        child: Column(mainAxisSize: MainAxisSize.min, crossAxisAlignment: CrossAxisAlignment.start, children: [
          Text(tr('sound'), style: Theme.of(context).textTheme.titleMedium),
          const SizedBox(height: 4),
          Text(tr('sound_hint'), style: Theme.of(context).textTheme.bodySmall),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(tr('sound_on')),
            value: p.enabled,
            onChanged: (v) => sounds.setDevice(p.copyWith(enabled: v)),
          ),
          Row(children: [
            Icon(p.volume == 0 ? Icons.volume_off_outlined : Icons.volume_up_outlined),
            Expanded(
              child: Slider(
                value: p.volume.toDouble(),
                max: 100,
                divisions: 20,
                label: '${p.volume}',
                semanticFormatterCallback: (v) => '${tr('volume')} ${v.round()}',
                onChanged: p.enabled ? (v) => sounds.setDevice(p.copyWith(volume: v.round())) : null,
                onChangeEnd: (_) => sounds.play('success'),
              ),
            ),
          ]),
          Text(tr('sound_theme'), style: Theme.of(context).textTheme.labelLarge),
          const SizedBox(height: 6),
          SegmentedButton<String>(
            segments: [for (final t in ['classic', 'soft', 'digital']) ButtonSegment(value: t, label: Text(tr('theme_$t')))],
            selected: {p.theme},
            onSelectionChanged: p.enabled
                ? (s) async {
                    await sounds.setDevice(p.copyWith(theme: s.first));
                    sounds.play('notify');
                  }
                : null,
          ),
          SwitchListTile(
            contentPadding: EdgeInsets.zero,
            title: Text(tr('haptics')),
            value: p.haptics,
            onChanged: (v) => sounds.setDevice(p.copyWith(haptics: v)),
          ),
          Align(
            alignment: AlignmentDirectional.centerEnd,
            child: OutlinedButton.icon(onPressed: () => sounds.play('notify'), icon: const Icon(Icons.notifications_active_outlined), label: Text(tr('test_sound'))),
          ),
        ]),
      ),
    );
  }
}
