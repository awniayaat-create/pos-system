import 'dart:convert';
import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:qalaa/core/brand.dart';

/// Draws every launcher icon from the mark itself: `flutter test tool/render_icons.dart`.
void main() {
  Future<void> icon(String path, int size, Color? back, Color gate, {double mark = .62}) async {
    final recorder = ui.PictureRecorder();
    final canvas = Canvas(recorder);
    final s = size.toDouble();
    if (back != null) canvas.drawRect(Rect.fromLTWH(0, 0, s, s), Paint()..color = back);
    canvas.translate(s * (1 - mark) / 2, s * (1 - mark) / 2 - s * .005);
    MarkPainter(color: Colors.white, gate: gate).paint(canvas, Size.square(s * mark));
    final image = await recorder.endRecording().toImage(size, size);
    final png = await image.toByteData(format: ui.ImageByteFormat.png);
    File(path)
      ..createSync(recursive: true)
      ..writeAsBytesSync(png!.buffer.asUint8List());
  }

  testWidgets('icons', (tester) async {
    await tester.runAsync(() async {
      const brick = Color(0xFFB5402A), night = Color(0xFF2B1B17), gold = Color(0xFFEDA52F);
      final ios = 'ios/Runner/Assets.xcassets/AppIcon.appiconset';
      final sizes = (jsonDecode(File('$ios/Contents.json').readAsStringSync()) as Map)['images'] as List;
      for (final (back, gate, res, apple) in [(brick, brick, 'android/app/src/main/res', ios), (night, gold, 'android/app/src/partner/res', 'ios/PartnerIcon')]) {
        for (final (name, dp) in const [('mdpi', 1.0), ('hdpi', 1.5), ('xhdpi', 2.0), ('xxhdpi', 3.0), ('xxxhdpi', 4.0)]) {
          await icon('$res/mipmap-$name/ic_launcher.png', (48 * dp).round(), back, gate);
          await icon('$res/mipmap-$name/ic_launcher_foreground.png', (108 * dp).round(), null, gate, mark: .42);
        }
        for (final i in sizes.cast<Map>()) {
          final pt = double.parse('${i['size']}'.split('x').first), scale = int.parse('${i['scale']}'[0]);
          await icon('$apple/${i['filename']}', (pt * scale).round(), back, gate);
        }
        await icon('build/store/${gate == brick ? 'customer' : 'partner'}-512.png', 512, back, gate);
      }
    });
  });
}
