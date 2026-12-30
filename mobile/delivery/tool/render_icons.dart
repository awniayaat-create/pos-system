import 'dart:convert';
import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:qalaa/core/brand.dart';

/// Draws every launcher icon from the mark itself: `flutter test tool/render_icons.dart`.
void main() {
  Future<void> icon(String path, int size, Color? back, {double mark = .62}) async {
    final recorder = ui.PictureRecorder();
    final canvas = Canvas(recorder);
    final s = size.toDouble();
    if (back != null) canvas.drawRect(Rect.fromLTWH(0, 0, s, s), Paint()..color = back);
    canvas.translate(s * (1 - mark) / 2, s * (1 - mark) / 2);
    MarkPainter(color: Colors.white, bolt: Color(0xFFFFC629)).paint(canvas, Size.square(s * mark));
    final image = await recorder.endRecording().toImage(size, size);
    final png = await image.toByteData(format: ui.ImageByteFormat.png);
    File(path)
      ..createSync(recursive: true)
      ..writeAsBytesSync(png!.buffer.asUint8List());
  }

  testWidgets('icons', (tester) async {
    await tester.runAsync(() async {
      const cobalt = Color(0xFF2340D9), night = Color(0xFF11183A);
      final ios = 'ios/Runner/Assets.xcassets/AppIcon.appiconset';
      final sizes = (jsonDecode(File('$ios/Contents.json').readAsStringSync()) as Map)['images'] as List;
      for (final (back, res, apple) in [(cobalt, 'android/app/src/main/res', ios), (night, 'android/app/src/partner/res', 'ios/PartnerIcon')]) {
        for (final (name, dp) in const [('mdpi', 1.0), ('hdpi', 1.5), ('xhdpi', 2.0), ('xxhdpi', 3.0), ('xxxhdpi', 4.0)]) {
          await icon('$res/mipmap-$name/ic_launcher.png', (48 * dp).round(), back);
          await icon('$res/mipmap-$name/ic_launcher_foreground.png', (108 * dp).round(), null, mark: .42);
        }
        for (final i in sizes.cast<Map>()) {
          final pt = double.parse('${i['size']}'.split('x').first), scale = int.parse('${i['scale']}'[0]);
          await icon('$apple/${i['filename']}', (pt * scale).round(), back);
        }
        if (back == cobalt) {
          await icon('web/favicon.png', 64, back);
          for (final n in const [192, 512]) {
            await icon('web/icons/Icon-$n.png', n, back);
            await icon('web/icons/Icon-maskable-$n.png', n, back, mark: .5);
          }
        }
        await icon('build/store/${back == cobalt ? 'customer' : 'partner'}-512.png', 512, back);
      }
    });
  });
}
