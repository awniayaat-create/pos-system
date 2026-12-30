import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import 'theme.dart';

/// The app's mark: the letter و as a comet of light, a flash in its eye. [t] draws it, tail first.
class WameedMark extends StatelessWidget {
  const WameedMark({super.key, this.size = 96, this.t = 1, this.color = Colors.white, this.bolt = const Color(0xFFFFC629)});
  final double size, t;
  final Color color, bolt;
  @override
  Widget build(BuildContext context) => CustomPaint(size: Size.square(size), painter: MarkPainter(t: t, color: color, bolt: bolt));
}

class MarkPainter extends CustomPainter {
  const MarkPainter({this.t = 1, required this.color, required this.bolt});
  final double t;
  final Color color, bolt;

  static const _eye = Offset(54, 36);

  @override
  void paint(Canvas canvas, Size size) {
    canvas
      ..save()
      ..scale(size.width / 100);
    // From the tip of the tail, round the head and back: the light arrives.
    final drawn = Curves.easeInOutCubic.transform((t / .72).clamp(0, 1));
    if (drawn > 0) {
      final letter = Path()
        ..fillType = PathFillType.evenOdd
        ..moveTo(54, 6)
        ..arcToPoint(const Offset(84, 36), radius: const Radius.circular(30))
        ..cubicTo(84, 66, 58, 90, 14, 95)
        ..cubicTo(36, 84, 49, 75, 54.5, 65.99)
        ..arcToPoint(const Offset(54, 6), radius: const Radius.circular(30), largeArc: true)
        ..close()
        ..addOval(Rect.fromCircle(center: _eye, radius: 18));
      canvas.save();
      if (drawn < 1) canvas.clipPath(Path()..moveTo(_eye.dx, _eye.dy)..arcTo(Rect.fromCircle(center: _eye, radius: 90), math.pi * .72, -math.pi * 2 * math.min(drawn, .9999), false)..close());
      canvas
        ..drawPath(letter, Paint()..color = color)
        ..restore();
    }
    // Then the flash: a ring of light goes out as it lands.
    final f = ((t - .72) / .28).clamp(0.0, 1.0);
    if (f > 0) {
      if (f < 1) canvas.drawCircle(_eye, 18 + 34 * f, Paint()..color = bolt.withValues(alpha: .5 * (1 - f)));
      final s = Curves.easeOutBack.transform(f) * 1.05;
      canvas
        ..translate(_eye.dx, _eye.dy)
        ..scale(s)
        ..drawPath(Path()..addPolygon(const [Offset(3, -13), Offset(-9, 2.5), Offset(-1, 2.5), Offset(-3, 13), Offset(9, -2.5), Offset(1, -2.5)], true), Paint()..color = bolt);
    }
    canvas.restore();
  }

  @override
  bool shouldRepaint(MarkPainter old) => old.t != t || old.color != color || old.bolt != bolt;
}

/// Ends a coloured header in one sweep, the way the mark's tail runs: full on the right, lifting to the left.
class Sweep extends CustomClipper<Path> {
  const Sweep({this.depth = 18});
  final double depth;
  @override
  Path getClip(Size size) => Path()
    ..lineTo(0, size.height - depth)
    ..cubicTo(size.width * .3, size.height - depth * .1, size.width * .62, size.height + depth * .12, size.width, size.height - depth * .45)
    ..lineTo(size.width, 0)
    ..close();

  @override
  bool shouldReclip(Sweep old) => old.depth != depth;
}

/// Slanted beams of light, faint, over large coloured surfaces.
class Beams extends CustomPainter {
  const Beams(this.color);
  final Color color;
  @override
  void paint(Canvas canvas, Size size) {
    canvas.clipRect(Offset.zero & size);
    final p = Paint()..color = color, lean = size.height * .55;
    for (final (at, wide) in const [(-.12, .16), (.12, .05), (.34, .24), (.68, .07), (.84, .18)]) {
      final x = at * size.width, w = wide * size.width;
      canvas.drawPath(Path()..addPolygon([Offset(x + lean, 0), Offset(x + w + lean, 0), Offset(x + w, size.height), Offset(x, size.height)], true), p);
    }
  }

  @override
  bool shouldRepaint(Beams old) => old.color != color;
}

/// The opening: the light is drawn, flashes, and the name comes in.
class Opening extends StatefulWidget {
  const Opening({super.key, required this.onDone, this.subtitle = 'اللي تشتهيه يوصل لباب بيتك', this.name = 'وميض'});
  final VoidCallback onDone;
  final String name, subtitle;
  @override
  State<Opening> createState() => _OpeningState();
}

class _OpeningState extends State<Opening> with SingleTickerProviderStateMixin {
  late final _c = AnimationController(vsync: this, duration: const Duration(milliseconds: 1700));
  bool _started = false;
  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    if (context.still) _c.value = 1;
    _c.forward().whenComplete(() => Future.delayed(const Duration(milliseconds: 250), () => mounted ? widget.onDone() : null));
  }

  @override
  void dispose() {
    _c.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        backgroundColor: Palette.day.brand,
        body: Center(
          child: AnimatedBuilder(
            animation: _c,
            builder: (_, _) {
              final words = Curves.easeOutCubic.transform(((_c.value - .6) / .4).clamp(0, 1));
              return Column(mainAxisSize: MainAxisSize.min, children: [
                WameedMark(size: 128, t: (_c.value / .8).clamp(0, 1)),
                const SizedBox(height: 14),
                Opacity(
                  opacity: words,
                  child: Transform.translate(
                    offset: Offset(0, 14 * (1 - words)),
                    child: Column(children: [
                      Text(widget.name, style: const TextStyle(fontSize: 38, height: 1.3, fontWeight: FontWeight.w700, color: Colors.white)),
                      Text(widget.subtitle, style: const TextStyle(fontSize: 15, color: Color(0xFFD5DDFF))),
                    ]),
                  ),
                ),
              ]);
            },
          ),
        ),
      );
}
