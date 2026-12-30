import 'package:flutter/foundation.dart';
import 'package:flutter/gestures.dart';
import 'package:material_ui/material_ui.dart';

import 'brand.dart';
import 'theme.dart';

/// Lists follow a dragging mouse too, as they follow a finger.
class AnyPointer extends MaterialScrollBehavior {
  const AnyPointer();
  @override
  Set<PointerDeviceKind> get dragDevices => PointerDeviceKind.values.toSet();
}

/// The app in a browser. A phone shows it whole; on a computer it keeps the width it was drawn for, in the middle, and
/// every page, sheet and dialog inside measures that width.
class Wide extends StatelessWidget {
  const Wide({super.key, required this.name, required this.line, required this.child, this.on = kIsWeb});
  final String name, line;
  final Widget child;
  final bool on;
  static const column = 480.0;

  @override
  Widget build(BuildContext context) {
    final media = MediaQuery.of(context);
    if (!on || media.size.width < 700) return child;
    final c = context.c;
    final gap = media.size.height > 700 ? 24.0 : 0.0;
    final size = Size(column, media.size.height - gap * 2);
    final app = Container(
      width: size.width,
      height: size.height,
      margin: EdgeInsets.symmetric(vertical: gap),
      clipBehavior: Clip.antiAlias,
      decoration: BoxDecoration(color: c.bg, borderRadius: BorderRadius.circular(gap), boxShadow: const [BoxShadow(color: Color(0x40000000), blurRadius: 40, offset: Offset(0, 12))]),
      child: MediaQuery(data: media.copyWith(size: size), child: child),
    );
    return Material(
      color: c.wall,
      child: Row(mainAxisAlignment: MainAxisAlignment.center, children: [
        if (media.size.width >= 1000) ...[
          SizedBox(
            width: 300,
            child: Column(mainAxisAlignment: MainAxisAlignment.center, crossAxisAlignment: CrossAxisAlignment.start, children: [
              const WameedMark(size: 120),
              const SizedBox(height: 18),
              Text(name, style: const TextStyle(color: Colors.white, fontSize: 32, fontWeight: FontWeight.w700)),
              Text(line, style: const TextStyle(color: Color(0xFFD5DDFF), fontSize: 17, height: 1.6)),
            ]),
          ),
          const SizedBox(width: 56),
        ],
        app,
      ]),
    );
  }
}
